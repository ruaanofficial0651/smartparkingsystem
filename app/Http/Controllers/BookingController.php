<?php

namespace App\Http\Controllers;

use App\Events\SlotAvailabilityUpdated;
use App\Models\Booking;
use App\Models\ParkingLocation;
use App\Models\ParkingSlot;
use App\Models\User;
use App\Notifications\AdminOperationalNotification;
use App\Notifications\BookingCancelledNotification;
use App\Notifications\BookingConfirmedNotification;
use App\Services\QrCodeService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class BookingController extends Controller
{
    public function index(Request $request): View
    {
        Booking::releaseExpiredHolds();

        $bookings = $request->user()->bookings()
            ->with(['slot.location', 'vehicle'])
            ->latest('starts_at')
            ->paginate(8);

        return view('bookings.index', ['bookings' => $bookings]);
    }

    public function hold(Request $request): RedirectResponse
    {
        Booking::releaseExpiredHolds();

        $data = $request->validate([
            'parking_slot_id' => ['required', 'integer', 'exists:parking_slots,id'],
            'vehicle_id' => ['required', 'integer', 'exists:vehicles,id'],
            'starts_at' => ['required', 'date_format:Y-m-d\\TH:i', 'after:now'],
            'duration' => ['required', 'integer', 'min:1', 'max:12'],
        ]);

        $vehicle = $request->user()->vehicles()->findOrFail($data['vehicle_id']);
        $startsAt = Carbon::parse($data['starts_at'], config('app.timezone'));
        $endsAt = $startsAt->copy()->addHours((int) $data['duration']);

        $booking = DB::transaction(function () use ($data, $request, $vehicle, $startsAt, $endsAt): Booking {
            $slot = ParkingSlot::query()
                ->whereKey($data['parking_slot_id'])
                ->where('status', 'available')
                ->lockForUpdate()
                ->firstOrFail();
            $location = ParkingLocation::query()
                ->whereKey($slot->parking_location_id)
                ->where('is_active', true)
                ->firstOrFail();

            if ($slot->vehicle_type !== 'any' && $slot->vehicle_type !== $vehicle->type) {
                throw ValidationException::withMessages([
                    'vehicle_id' => 'This space is not configured for the selected vehicle type.',
                ]);
            }

            if ($slot->is_ev && ! $vehicle->is_ev) {
                throw ValidationException::withMessages([
                    'vehicle_id' => 'This charging space is reserved for electric vehicles.',
                ]);
            }

            if ($startsAt->toDateString() !== $endsAt->toDateString()
                || $startsAt->format('H:i:s') < $location->opens_at
                || $endsAt->format('H:i:s') > $location->closes_at) {
                throw ValidationException::withMessages([
                    'starts_at' => 'The selected time is outside this facility’s opening hours.',
                ]);
            }

            $hasConflict = $slot->bookings()
                ->where(function (Builder $query) use ($startsAt, $endsAt): void {
                    $query->where('status', 'checked_in')
                        ->orWhere(function (Builder $reservationQuery) use ($startsAt, $endsAt): void {
                            $reservationQuery->where('status', 'confirmed')
                                ->where('starts_at', '<', $endsAt)
                                ->where('ends_at', '>', $startsAt);
                        })
                        ->orWhere(function (Builder $holdQuery) use ($startsAt, $endsAt): void {
                            $holdQuery->where('status', 'holding')
                                ->where('hold_expires_at', '>', now())
                                ->where('starts_at', '<', $endsAt)
                                ->where('ends_at', '>', $startsAt);
                        });
                })
                ->exists();

            if ($hasConflict) {
                abort(409, 'This slot was just reserved by someone else. Please choose another.');
            }

            $newBooking = Booking::create([
                'reference' => 'PKG-'.now()->format('Ymd').'-'.Str::upper(Str::random(6)),
                'user_id' => $request->user()->id,
                'vehicle_id' => $vehicle->id,
                'parking_slot_id' => $slot->id,
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
                'hourly_rate' => $location->hourly_rate,
                'total_amount' => $location->hourly_rate * (int) $data['duration'],
                'status' => 'holding',
                'payment_status' => 'unpaid',
                'hold_expires_at' => now()->addMinutes(5),
            ]);

            SlotAvailabilityUpdated::forSlot($slot, 'reserved', 'held');

            return $newBooking;
        });

        return redirect()->route('bookings.show', $booking)->with('success', 'Your slot is held for five minutes. Complete checkout to confirm your reservation.');
    }

    public function show(Request $request, Booking $booking): View
    {
        abort_unless($booking->user_id === $request->user()->id, 404);

        if ($booking->status === 'holding' && ! $booking->hold_expires_at?->isFuture()) {
            $booking->update(['status' => 'expired', 'hold_expires_at' => null]);
            $booking->refresh();
        }

        $booking->load(['slot.location', 'vehicle']);

        $qrSvg = null;
        if (in_array($booking->status, ['confirmed', 'checked_in'], true)) {
            $qrService = app(QrCodeService::class);
            $qrSvg = $qrService->generateSvg($qrService->payload($booking), 180);
        }

        return view('bookings.show', [
            'booking' => $booking,
            'qrSvg' => $qrSvg,
        ]);
    }

    public function pay(Request $request, Booking $booking): RedirectResponse
    {
        abort_unless($booking->user_id === $request->user()->id, 404);

        $data = $request->validate([
            'payment_method' => ['required', 'in:sandbox_upi,sandbox_card,pay_at_facility'],
            'simulate_failure' => ['nullable', 'boolean'],
        ]);

        $result = DB::transaction(function () use ($booking, $data, $request): array {
            $lockedBooking = Booking::query()->whereKey($booking->id)->lockForUpdate()->firstOrFail();

            // 1. Prevent duplicate payments
            if ($lockedBooking->status === 'confirmed' && $lockedBooking->payment_status === 'paid') {
                return [
                    'success' => false,
                    'message' => 'Payment has already been processed for this reservation.',
                ];
            }

            // 2. Check hold status
            if ($lockedBooking->status !== 'holding' || ! $lockedBooking->hold_expires_at?->isFuture()) {
                return [
                    'success' => false,
                    'message' => 'The 5-minute reservation hold has expired. Please select a space again.',
                ];
            }

            // 3. Simulate failure test case
            if ($request->boolean('simulate_failure')) {
                return [
                    'success' => false,
                    'message' => 'Payment declined by gateway simulation (Insufficient balance / Card declined). You can retry before the 5-minute hold expires.',
                ];
            }

            // 4. Process payment in Sandbox mode
            $isOnlinePayment = in_array($data['payment_method'], ['sandbox_upi', 'sandbox_card'], true);
            $txnId = $isOnlinePayment ? 'TXN-SB-'.now()->format('YmdHis').'-'.strtoupper(Str::random(6)) : null;
            $paymentStatus = $isOnlinePayment ? 'paid' : 'unpaid';

            $lockedBooking->update([
                'status' => 'confirmed',
                'payment_status' => $paymentStatus,
                'payment_method' => $data['payment_method'],
                'transaction_id' => $txnId,
                'hold_expires_at' => null,
            ]);

            SlotAvailabilityUpdated::forSlot($lockedBooking->slot, 'reserved', 'confirmed');

            $lockedBooking->loadMissing(['user', 'slot.location', 'vehicle']);
            $lockedBooking->user?->notify(new BookingConfirmedNotification($lockedBooking));

            $admins = User::query()
                ->where('role', 'admin')
                ->orWhere(function (Builder $q) use ($lockedBooking): void {
                    $q->whereIn('role', ['operator', 'staff'])
                        ->where('assigned_location_id', $lockedBooking->slot?->parking_location_id);
                })
                ->get();

            if ($admins->isNotEmpty()) {
                Notification::send($admins, new AdminOperationalNotification(
                    title: 'New Booking Confirmed',
                    message: "Booking {$lockedBooking->reference} confirmed for slot {$lockedBooking->slot?->code} by {$lockedBooking->user?->name}.",
                    eventType: 'new_booking',
                    url: route('admin.dashboard', ['location' => $lockedBooking->slot?->parking_location_id]),
                    meta: ['booking_id' => $lockedBooking->id, 'reference' => $lockedBooking->reference]
                ));
            }

            $methodLabel = match ($data['payment_method']) {
                'sandbox_upi' => 'UPI (Sandbox)',
                'sandbox_card' => 'Card (Sandbox)',
                default => 'Pay at Facility',
            };

            $successMsg = $isOnlinePayment
                ? 'Payment of ₹'.number_format((float) $lockedBooking->total_amount, 2)." confirmed via {$methodLabel}. Ref: {$txnId}"
                : 'Reservation confirmed. Total amount ₹'.number_format((float) $lockedBooking->total_amount, 2).' is payable upon arrival.';

            return [
                'success' => true,
                'message' => $successMsg,
            ];
        });

        if (! $result['success']) {
            return redirect()->route('bookings.show', $booking)->with('error', $result['message']);
        }

        return redirect()->route('bookings.show', $booking)->with('success', $result['message']);
    }

    public function confirm(Request $request, Booking $booking): RedirectResponse
    {
        // Backward-compatible shortcut for confirming with payment due on arrival
        $request->merge(['payment_method' => 'pay_at_facility']);

        return $this->pay($request, $booking);
    }

    public function cancel(Request $request, Booking $booking): RedirectResponse
    {
        abort_unless($booking->user_id === $request->user()->id, 404);

        if (! in_array($booking->status, ['holding', 'confirmed'], true) || $booking->starts_at->isPast()) {
            return back()->with('error', 'This booking can no longer be cancelled online.');
        }

        $now = now();
        $minutesUntilStart = (int) $now->diffInMinutes($booking->starts_at, false);

        if ($minutesUntilStart <= 0) {
            return back()->with('error', 'Reservations cannot be cancelled after the scheduled arrival time.');
        }

        // Tiered cancellation policy from specification:
        // > 2 hours before entry: 100% refund
        // 1 - 2 hours before entry: 50% refund
        // < 1 hour before entry: No refund (0%)
        $refundPercentage = 0;
        if ($minutesUntilStart > 120) {
            $refundPercentage = 100;
        } elseif ($minutesUntilStart >= 60) {
            $refundPercentage = 50;
        } else {
            $refundPercentage = 0;
        }

        $refundAmount = 0.00;
        if ($booking->payment_status === 'paid') {
            $refundAmount = round(((float) $booking->total_amount * $refundPercentage) / 100, 2);
        }

        $paymentStatus = match ($refundPercentage) {
            100 => 'refunded',
            50 => 'partially_refunded',
            default => ($booking->payment_status === 'paid' ? 'paid_no_refund' : 'cancelled'),
        };

        $booking->update([
            'status' => 'cancelled',
            'cancelled_at' => $now,
            'hold_expires_at' => null,
            'refund_amount' => $refundAmount,
            'payment_status' => $paymentStatus,
        ]);

        SlotAvailabilityUpdated::forSlot($booking->slot, 'available', 'cancelled');

        $booking->loadMissing(['user', 'slot.location', 'vehicle']);
        $booking->user?->notify(new BookingCancelledNotification($booking));

        $admins = User::query()
            ->where('role', 'admin')
            ->orWhere(function (Builder $q) use ($booking): void {
                $q->whereIn('role', ['operator', 'staff'])
                    ->where('assigned_location_id', $booking->slot?->parking_location_id);
            })
            ->get();

        if ($admins->isNotEmpty()) {
            Notification::send($admins, new AdminOperationalNotification(
                title: 'Booking Cancelled',
                message: "Booking {$booking->reference} for slot {$booking->slot?->code} was cancelled.",
                eventType: 'booking_cancelled',
                url: route('admin.dashboard', ['location' => $booking->slot?->parking_location_id]),
                meta: ['booking_id' => $booking->id, 'reference' => $booking->reference]
            ));
        }

        $message = 'Booking cancelled successfully.';
        if ($refundAmount > 0) {
            $message .= ' A refund of ₹'.number_format($refundAmount, 2)." ({$refundPercentage}%) has been credited to your payment method (Sandbox).";
        } elseif ($booking->payment_status === 'paid') {
            $message .= ' Under the cancellation policy (less than 1 hour before arrival), no refund is applicable.';
        }

        return redirect()->route('bookings.index')->with('success', $message);
    }
}
