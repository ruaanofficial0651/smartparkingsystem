<?php

namespace App\Http\Controllers;

use App\Events\SlotAvailabilityUpdated;
use App\Models\Booking;
use App\Models\ParkingLocation;
use App\Models\ParkingSlot;
use App\Models\User;
use App\Notifications\AdminOperationalNotification;
use App\Services\AnalyticsService;
use App\Services\QrCodeService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\View\View;

class AdminController extends Controller
{
    public function index(Request $request, AnalyticsService $analyticsService): View
    {
        Booking::releaseExpiredHolds();

        $user = $request->user();

        if ($user->isSuperAdmin()) {
            $locations = ParkingLocation::query()->with('slots')->orderBy('name')->get();
            $selectedLocation = $locations->firstWhere('id', (int) $request->query('location')) ?? $locations->first();
        } else {
            abort_if(! $user->assigned_location_id, 403, 'You do not have an assigned parking facility.');
            $locations = ParkingLocation::query()->whereKey($user->assigned_location_id)->with('slots')->get();
            $selectedLocation = $locations->first();
            abort_if(! $selectedLocation, 403, 'Your assigned facility was not found.');
        }

        $targetSlots = $selectedLocation ? $selectedLocation->slots : collect();
        $targetSlotIds = $targetSlots->pluck('id')->all();

        $occupiedSlotIds = Booking::query()
            ->whereIn('parking_slot_id', $targetSlotIds)
            ->where('status', 'checked_in')
            ->pluck('parking_slot_id')->all();

        $heldSlotIds = Booking::query()
            ->whereIn('parking_slot_id', $targetSlotIds)
            ->where('status', 'holding')
            ->where('hold_expires_at', '>', now())
            ->pluck('parking_slot_id')->all();

        $reservedSlotIds = Booking::query()
            ->whereIn('parking_slot_id', $targetSlotIds)
            ->where('status', 'confirmed')
            ->where('starts_at', '<', now()->addHour())
            ->where('ends_at', '>', now())
            ->pluck('parking_slot_id')->all();

        $totalSlots = $selectedLocation ? $targetSlots->count() : ParkingSlot::count();
        $maintenanceCount = $targetSlots->where('status', 'maintenance')->count();
        $blockedCount = $targetSlots->where('status', 'blocked')->count();

        $todayBookings = Booking::query()
            ->whereIn('parking_slot_id', $targetSlotIds)
            ->whereDate('starts_at', today())
            ->whereNotIn('status', ['cancelled', 'expired'])
            ->count();

        $recentBookings = Booking::query()
            ->whereIn('parking_slot_id', $targetSlotIds)
            ->with(['user', 'vehicle', 'slot.location'])
            ->latest('starts_at')
            ->limit(8)
            ->get();

        $analytics = $analyticsService->forLocation($selectedLocation);

        return view('admin.dashboard', [
            'locations' => $locations,
            'selectedLocation' => $selectedLocation,
            'occupiedCount' => count(array_unique($occupiedSlotIds)),
            'heldCount' => count(array_unique($heldSlotIds)),
            'totalSlots' => $totalSlots,
            'maintenanceCount' => $maintenanceCount,
            'blockedCount' => $blockedCount,
            'todayBookings' => $todayBookings,
            'recentBookings' => $recentBookings,
            'occupiedSlotIds' => $occupiedSlotIds,
            'heldSlotIds' => $heldSlotIds,
            'reservedSlotIds' => $reservedSlotIds,
            'analytics' => $analytics,
        ]);
    }

    public function scanner(Request $request): View
    {
        Booking::releaseExpiredHolds();

        $user = $request->user();
        $location = $user->isSuperAdmin() ? null : $user->assignedLocation;

        return view('admin.scanner', [
            'user' => $user,
            'assignedLocation' => $location,
        ]);
    }

    public function verifyScan(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:1000'],
        ]);

        $rawCode = trim($data['code']);
        $reference = null;
        $signature = null;
        $qrService = app(QrCodeService::class);

        if (str_starts_with($rawCode, QrCodeService::ENCRYPTED_PAYLOAD_PREFIX)) {
            $reference = $qrService->decryptReference($rawCode);

            if ($reference === null) {
                return response()->json([
                    'valid' => false,
                    'error' => 'invalid_qr',
                    'message' => 'This QR pass is invalid or cannot be decrypted.',
                ], 422);
            }
        } else {
            // Parse older signed JSON QR payloads and reference URLs.
            if (str_starts_with($rawCode, '{') && str_ends_with($rawCode, '}')) {
                $parsed = json_decode($rawCode, true);
                if (is_array($parsed) && isset($parsed['ref'])) {
                    $reference = $parsed['ref'];
                    $signature = $parsed['sig'] ?? null;
                }
            }

            if (! $reference && str_contains($rawCode, 'ref=')) {
                $urlParts = parse_url($rawCode);
                if (isset($urlParts['query'])) {
                    parse_str($urlParts['query'], $query);
                    $reference = $query['ref'] ?? null;
                    $signature = $query['sig'] ?? null;
                }
            }

            if (! $reference) {
                $reference = strtoupper($rawCode);
            }
        }

        $booking = Booking::with(['user', 'vehicle', 'slot.location'])->where('reference', $reference)->first();

        if (! $booking) {
            return response()->json([
                'valid' => false,
                'error' => 'not_found',
                'message' => "No reservation matches reference: {$reference}",
            ], 404);
        }

        $user = $request->user();
        $location = $booking->slot->location;

        // 1. Signature validity check
        $signatureValid = true;
        if ($signature !== null) {
            $signatureValid = $qrService->verifySignature($booking, $signature);
        }

        // 2. Facility verification (strict server-side check)
        $facilityMatch = $user->canManageLocation($location->id);

        // 3. Status checks
        $isConfirmed = $booking->status === 'confirmed';
        $isCheckedIn = $booking->status === 'checked_in';
        $statusValid = in_array($booking->status, ['confirmed', 'checked_in'], true);

        // 4. Timing checks
        $arrivalWindowOpen = $booking->starts_at->lte(now()->addMinutes(30));
        $withinStay = $booking->ends_at->isFuture();

        // 5. Early check-in conflict check
        $hasSlotConflict = false;
        if ($isConfirmed) {
            $hasSlotConflict = Booking::query()
                ->where('parking_slot_id', $booking->parking_slot_id)
                ->where('id', '!=', $booking->id)
                ->where(function (Builder $query): void {
                    $query->where('status', 'checked_in')
                        ->orWhere(function (Builder $q): void {
                            $q->whereIn('status', ['confirmed', 'checked_in'])
                                ->where('starts_at', '<=', now())
                                ->where('ends_at', '>', now());
                        });
                })
                ->exists();
        }

        $canCheckIn = $facilityMatch && $isConfirmed && $arrivalWindowOpen && $withinStay && ! $hasSlotConflict;
        $canCheckOut = $facilityMatch && $isCheckedIn;

        $message = 'Pass verified.';
        if (! $signatureValid) {
            $message = 'Security warning: Digital QR signature mismatch.';
        } elseif (! $facilityMatch) {
            $message = "Facility mismatch: Pass is for {$location->name}, but your station is {$user->assignedLocation?->name}.";
        } elseif (! $statusValid) {
            $message = "Invalid booking status: Reservation is {$booking->status}.";
        } elseif ($isConfirmed && ! $arrivalWindowOpen) {
            $message = "Too early: Arrival window opens at {$booking->starts_at->subMinutes(30)->format('g:i A')} (30 mins before reservation).";
        } elseif ($isConfirmed && ! $withinStay) {
            $message = "Reservation expired at {$booking->ends_at->format('g:i A')}.";
        } elseif ($hasSlotConflict) {
            $message = "Slot {$booking->slot->code} is currently occupied by another vehicle. Wait for them to exit.";
        } elseif ($canCheckIn) {
            $message = "Ready for check-in: Welcome {$booking->user?->name}.";
        } elseif ($canCheckOut) {
            $overstayCheck = $booking->calculateOverstay(now());
            if ($overstayCheck['amount'] > 0) {
                $message = "Vehicle on site: Overstay of {$overstayCheck['minutes']} min detected (+₹{$overstayCheck['amount']}). Ready for departure.";
            } else {
                $message = 'Vehicle on site: Ready for departure check-out.';
            }
        }

        return response()->json([
            'valid' => $facilityMatch && $statusValid && ($canCheckIn || $canCheckOut),
            'booking' => [
                'id' => $booking->id,
                'reference' => $booking->reference,
                'driver_name' => $booking->user?->name,
                'driver_email' => $booking->user?->email,
                'vehicle_registration' => $booking->vehicle?->registration,
                'vehicle_model' => $booking->vehicle?->model ?: ucfirst($booking->vehicle?->type),
                'vehicle_type' => $booking->vehicle?->type,
                'is_ev' => (bool) $booking->vehicle?->is_ev,
                'location_id' => $location->id,
                'location_name' => $location->name,
                'location_address' => $location->address,
                'slot_code' => $booking->slot?->code,
                'slot_floor' => $booking->slot?->floor,
                'slot_zone' => $booking->slot?->zone,
                'status' => $booking->status,
                'payment_status' => $booking->payment_status,
                'total_amount' => (float) $booking->total_amount,
                'starts_at' => $booking->starts_at->format('D, M j, g:i A'),
                'ends_at' => $booking->ends_at->format('D, M j, g:i A'),
                'entry_at' => $booking->entry_at?->format('g:i A'),
                'exit_at' => $booking->exit_at?->format('g:i A'),
                'overstay_minutes' => $booking->overstay_minutes,
                'overstay_amount' => (float) $booking->overstay_amount,
            ],
            'checks' => [
                'booking_exists' => true,
                'signature_valid' => $signatureValid,
                'payment_valid' => $statusValid,
                'facility_match' => $facilityMatch,
                'vehicle_valid' => true,
                'timing_valid' => $isCheckedIn || $booking->status === 'completed' || ($arrivalWindowOpen && $withinStay),
                'slot_available' => ! $hasSlotConflict,
            ],
            'actions' => [
                'can_check_in' => $canCheckIn,
                'can_check_out' => $canCheckOut,
            ],
            'message' => $message,
        ]);
    }

    public function processScan(Request $request): JsonResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'booking_id' => ['required', 'integer', 'exists:bookings,id'],
            'action' => ['required', 'in:check_in,check_out'],
        ]);

        $booking = Booking::with(['slot.location', 'vehicle', 'user'])->findOrFail($data['booking_id']);

        if (! $user->canManageLocation($booking->slot->parking_location_id)) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized: This reservation does not belong to your assigned facility.',
            ], 403);
        }

        $result = DB::transaction(function () use ($booking, $data): array {
            $lockedBooking = Booking::query()->whereKey($booking->id)->lockForUpdate()->firstOrFail();

            if ($data['action'] === 'check_in') {
                if ($lockedBooking->status !== 'confirmed') {
                    return ['success' => false, 'message' => 'Only confirmed reservations can be checked in.'];
                }

                if (! $lockedBooking->starts_at->lte(now()->addMinutes(30)) || ! $lockedBooking->ends_at->isFuture()) {
                    return ['success' => false, 'message' => 'Check-in is only permitted within 30 minutes before arrival and before the stay ends.'];
                }

                $isOccupiedOrActive = Booking::query()
                    ->where('parking_slot_id', $lockedBooking->parking_slot_id)
                    ->where('id', '!=', $lockedBooking->id)
                    ->where(function (Builder $query): void {
                        $query->where('status', 'checked_in')
                            ->orWhere(function (Builder $q): void {
                                $q->whereIn('status', ['confirmed', 'checked_in'])
                                    ->where('starts_at', '<=', now())
                                    ->where('ends_at', '>', now());
                            });
                    })
                    ->exists();

                if ($isOccupiedOrActive) {
                    return ['success' => false, 'message' => 'Slot is currently occupied or actively reserved by another vehicle.'];
                }

                $lockedBooking->update(['status' => 'checked_in', 'entry_at' => now()]);

                SlotAvailabilityUpdated::forSlot($lockedBooking->slot, 'occupied', 'checked_in');

                $admins = User::query()
                    ->where('role', 'admin')
                    ->orWhere(function (Builder $q) use ($lockedBooking): void {
                        $q->whereIn('role', ['operator', 'staff'])
                            ->where('assigned_location_id', $lockedBooking->slot?->parking_location_id);
                    })
                    ->get();

                if ($admins->isNotEmpty()) {
                    Notification::send($admins, new AdminOperationalNotification(
                        title: 'Vehicle Check-in',
                        message: "Vehicle {$lockedBooking->vehicle?->registration} checked in at slot {$lockedBooking->slot?->code}.",
                        eventType: 'vehicle_entered',
                        url: route('admin.dashboard', ['location' => $lockedBooking->slot?->parking_location_id]),
                        meta: ['booking_id' => $lockedBooking->id, 'action' => 'check_in']
                    ));
                }

                return [
                    'success' => true,
                    'message' => "Vehicle {$lockedBooking->vehicle?->registration} checked in at ".now()->format('g:i A').'.',
                    'status' => 'checked_in',
                    'entry_at' => now()->format('g:i A'),
                ];
            }

            if ($data['action'] === 'check_out') {
                if ($lockedBooking->status !== 'checked_in') {
                    return ['success' => false, 'message' => 'Only currently checked-in vehicles can be checked out.'];
                }

                $exitTime = now();
                $overstay = $lockedBooking->calculateOverstay($exitTime);
                $newTotal = round((float) $lockedBooking->total_amount + $overstay['amount'], 2);

                $lockedBooking->update([
                    'status' => 'completed',
                    'payment_status' => 'paid',
                    'exit_at' => $exitTime,
                    'overstay_minutes' => $overstay['minutes'],
                    'overstay_amount' => $overstay['amount'],
                    'total_amount' => $newTotal,
                ]);

                SlotAvailabilityUpdated::forSlot($lockedBooking->slot, 'available', 'checked_out');

                $admins = User::query()
                    ->where('role', 'admin')
                    ->orWhere(function (Builder $q) use ($lockedBooking): void {
                        $q->whereIn('role', ['operator', 'staff'])
                            ->where('assigned_location_id', $lockedBooking->slot?->parking_location_id);
                    })
                    ->get();

                if ($admins->isNotEmpty()) {
                    Notification::send($admins, new AdminOperationalNotification(
                        title: 'Vehicle Check-out',
                        message: "Vehicle {$lockedBooking->vehicle?->registration} checked out from slot {$lockedBooking->slot?->code}.",
                        eventType: 'vehicle_exited',
                        url: route('admin.dashboard', ['location' => $lockedBooking->slot?->parking_location_id]),
                        meta: ['booking_id' => $lockedBooking->id, 'action' => 'check_out']
                    ));
                }

                $msg = "Vehicle {$lockedBooking->vehicle?->registration} checked out at ".$exitTime->format('g:i A').'.';
                if ($overstay['amount'] > 0) {
                    $msg .= " Overstay duration: {$overstay['minutes']} min. Extra charge: ₹".number_format($overstay['amount'], 2).' applied.';
                } else {
                    $msg .= ' Session completed.';
                }

                return [
                    'success' => true,
                    'message' => $msg,
                    'status' => 'completed',
                    'exit_at' => $exitTime->format('g:i A'),
                    'overstay_minutes' => $overstay['minutes'],
                    'overstay_amount' => $overstay['amount'],
                    'total_amount' => $newTotal,
                ];
            }

            return ['success' => false, 'message' => 'Invalid action.'];
        });

        return response()->json($result, $result['success'] ? 200 : 422);
    }

    public function storeSlot(Request $request): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'parking_location_id' => ['required', 'integer', 'exists:parking_locations,id'],
            'code' => ['required', 'string', 'max:20'],
            'floor' => ['required', 'string', 'max:30'],
            'zone' => ['required', 'string', 'max:30'],
            'vehicle_type' => ['required', 'in:any,car,suv,two_wheeler,van'],
            'slot_type' => ['required', 'in:regular,ev,accessible,vip,two_wheeler,large_vehicle'],
            'is_ev' => ['nullable', 'boolean'],
            'charging_rate' => ['nullable', 'string', 'max:50'],
            'charging_cost_per_hour' => ['nullable', 'numeric', 'min:0', 'max:999.99'],
        ]);

        abort_unless($user->canManageLocation((int) $data['parking_location_id']), 403, 'Unauthorized access to this facility.');

        $data['code'] = strtoupper(trim($data['code']));
        $data['is_ev'] = $request->boolean('is_ev') || $data['slot_type'] === 'ev';

        if (ParkingSlot::where('parking_location_id', $data['parking_location_id'])->where('code', $data['code'])->exists()) {
            return back()->with('error', "Slot {$data['code']} already exists at this facility.");
        }

        ParkingSlot::create([
            'parking_location_id' => $data['parking_location_id'],
            'code' => $data['code'],
            'floor' => $data['floor'],
            'zone' => $data['zone'],
            'vehicle_type' => $data['vehicle_type'],
            'slot_type' => $data['slot_type'],
            'is_ev' => $data['is_ev'],
            'charging_rate' => $data['charging_rate'] ?? null,
            'charging_cost_per_hour' => $data['charging_cost_per_hour'] ?? null,
            'status' => 'available',
        ]);

        return back()->with('success', "Slot {$data['code']} created successfully.");
    }

    public function updateSlot(Request $request, ParkingSlot $slot): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->canManageLocation($slot->parking_location_id), 403, 'Unauthorized access to this facility.');

        $data = $request->validate([
            'status' => ['required', 'in:available,maintenance,blocked'],
            'floor' => ['nullable', 'string', 'max:30'],
            'zone' => ['nullable', 'string', 'max:30'],
            'vehicle_type' => ['nullable', 'in:any,car,suv,two_wheeler,van'],
            'slot_type' => ['nullable', 'in:regular,ev,accessible,vip,two_wheeler,large_vehicle'],
            'is_ev' => ['nullable', 'boolean'],
            'charging_rate' => ['nullable', 'string', 'max:50'],
            'charging_cost_per_hour' => ['nullable', 'numeric', 'min:0', 'max:999.99'],
        ]);

        $updated = DB::transaction(function () use ($data, $slot, $request): bool {
            $lockedSlot = ParkingSlot::query()->whereKey($slot->id)->lockForUpdate()->firstOrFail();

            $hasBooking = $lockedSlot->bookings()
                ->whereIn('status', ['confirmed', 'checked_in', 'holding'])
                ->where('ends_at', '>', now())
                ->where(function ($query): void {
                    $query->whereIn('status', ['confirmed', 'checked_in'])
                        ->orWhere(fn ($holdQuery) => $holdQuery->where('hold_expires_at', '>', now()));
                })
                ->exists();

            if (in_array($data['status'], ['maintenance', 'blocked'], true) && $hasBooking) {
                return false;
            }

            $updatePayload = ['status' => $data['status']];
            if (isset($data['floor'])) {
                $updatePayload['floor'] = $data['floor'];
            }
            if (isset($data['zone'])) {
                $updatePayload['zone'] = $data['zone'];
            }
            if (isset($data['vehicle_type'])) {
                $updatePayload['vehicle_type'] = $data['vehicle_type'];
            }
            if (isset($data['slot_type'])) {
                $updatePayload['slot_type'] = $data['slot_type'];
            }
            if ($request->has('is_ev')) {
                $updatePayload['is_ev'] = $request->boolean('is_ev');
            }
            if (array_key_exists('charging_rate', $data)) {
                $updatePayload['charging_rate'] = $data['charging_rate'];
            }
            if (array_key_exists('charging_cost_per_hour', $data)) {
                $updatePayload['charging_cost_per_hour'] = $data['charging_cost_per_hour'];
            }

            $lockedSlot->update($updatePayload);

            SlotAvailabilityUpdated::forSlot($lockedSlot, $data['status'], 'status_updated');

            $admins = User::query()
                ->where('role', 'admin')
                ->orWhere(function (Builder $q) use ($lockedSlot): void {
                    $q->whereIn('role', ['operator', 'staff'])
                        ->where('assigned_location_id', $lockedSlot->parking_location_id);
                })
                ->get();

            if ($admins->isNotEmpty()) {
                Notification::send($admins, new AdminOperationalNotification(
                    title: 'Slot Status Updated',
                    message: "Slot {$lockedSlot->code} status changed to {$data['status']}.",
                    eventType: 'slot_status_changed',
                    url: route('admin.dashboard', ['location' => $lockedSlot->parking_location_id]),
                    meta: ['slot_id' => $lockedSlot->id, 'new_status' => $data['status']]
                ));
            }

            return true;
        });

        if (! $updated) {
            return back()->with('error', 'A slot with a live booking or active hold cannot be closed or blocked.');
        }

        return back()->with('success', 'Slot updated successfully.');
    }

    public function storeLocation(Request $request): RedirectResponse
    {
        abort_unless($request->user()->isSuperAdmin(), 403, 'Only administrators can create facilities.');

        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'city' => ['required', 'string', 'max:80'],
            'address' => ['required', 'string', 'max:180'],
            'hourly_rate' => ['required', 'numeric', 'min:1', 'max:500'],
            'capacity' => ['required', 'integer', 'min:8', 'max:80'],
        ]);

        DB::transaction(function () use ($data): void {
            $baseSlug = Str::slug($data['name'].'-'.$data['city']);
            $slug = $baseSlug;
            $suffix = 2;

            while (ParkingLocation::where('slug', $slug)->exists()) {
                $slug = $baseSlug.'-'.$suffix;
                $suffix++;
            }

            $location = ParkingLocation::create([
                'name' => $data['name'],
                'slug' => $slug,
                'city' => $data['city'],
                'address' => $data['address'],
                'hourly_rate' => $data['hourly_rate'],
                'opens_at' => '06:00:00',
                'closes_at' => '23:00:00',
                'is_active' => true,
            ]);

            foreach (range(1, (int) $data['capacity']) as $number) {
                ParkingSlot::create([
                    'parking_location_id' => $location->id,
                    'code' => 'A'.str_pad((string) $number, 2, '0', STR_PAD_LEFT),
                    'floor' => $number > 20 ? 'Level 1' : 'Ground',
                    'zone' => $number >= 21 ? 'EV charging' : 'General',
                    'vehicle_type' => 'any',
                    'slot_type' => $number >= 21 ? 'ev' : 'regular',
                    'is_ev' => $number >= 21,
                    'charging_rate' => $number >= 21 ? '22 kW AC' : null,
                    'charging_cost_per_hour' => $number >= 21 ? 50.00 : null,
                    'status' => 'available',
                ]);
            }
        });

        return redirect()->route('admin.dashboard')->with('success', 'Parking facility and slots created.');
    }

    public function updateBooking(Request $request, Booking $booking): RedirectResponse
    {
        $user = $request->user();
        $booking->loadMissing('slot');
        abort_unless($user->canManageLocation($booking->slot->parking_location_id), 403, 'Unauthorized access to this facility.');

        $data = $request->validate(['action' => ['required', 'in:check_in,check_out']]);

        $result = DB::transaction(function () use ($booking, $data): array {
            $lockedBooking = Booking::query()->whereKey($booking->id)->lockForUpdate()->firstOrFail();

            if ($data['action'] === 'check_in') {
                if ($lockedBooking->status !== 'confirmed') {
                    return ['success' => false, 'message' => 'Only confirmed reservations can be checked in.'];
                }

                if (! $lockedBooking->starts_at->lte(now()->addMinutes(30)) || ! $lockedBooking->ends_at->isFuture()) {
                    return ['success' => false, 'message' => 'Check-in is only permitted within 30 minutes before arrival and before the stay ends.'];
                }

                // 30-minute early check-in conflict fix:
                // Check if the slot is currently occupied by another vehicle or has an active reservation in progress
                $isOccupiedOrActive = Booking::query()
                    ->where('parking_slot_id', $lockedBooking->parking_slot_id)
                    ->where('id', '!=', $lockedBooking->id)
                    ->where(function (Builder $query): void {
                        $query->where('status', 'checked_in')
                            ->orWhere(function (Builder $q): void {
                                $q->whereIn('status', ['confirmed', 'checked_in'])
                                    ->where('starts_at', '<=', now())
                                    ->where('ends_at', '>', now());
                            });
                    })
                    ->exists();

                if ($isOccupiedOrActive) {
                    return ['success' => false, 'message' => 'Cannot check in early: this parking slot is currently occupied or actively reserved by another vehicle.'];
                }

                $lockedBooking->update(['status' => 'checked_in', 'entry_at' => now()]);

                SlotAvailabilityUpdated::forSlot($lockedBooking->slot, 'occupied', 'checked_in');

                $admins = User::query()
                    ->where('role', 'admin')
                    ->orWhere(function (Builder $q) use ($lockedBooking): void {
                        $q->whereIn('role', ['operator', 'staff'])
                            ->where('assigned_location_id', $lockedBooking->slot?->parking_location_id);
                    })
                    ->get();

                if ($admins->isNotEmpty()) {
                    Notification::send($admins, new AdminOperationalNotification(
                        title: 'Vehicle Check-in',
                        message: "Vehicle {$lockedBooking->vehicle?->registration} checked in at slot {$lockedBooking->slot?->code}.",
                        eventType: 'vehicle_entered',
                        url: route('admin.dashboard', ['location' => $lockedBooking->slot?->parking_location_id]),
                        meta: ['booking_id' => $lockedBooking->id, 'action' => 'check_in']
                    ));
                }

                return ['success' => true, 'message' => "Vehicle {$lockedBooking->vehicle?->registration} checked in successfully."];
            }

            if ($data['action'] === 'check_out') {
                if ($lockedBooking->status !== 'checked_in') {
                    return ['success' => false, 'message' => 'Only currently checked-in vehicles can be checked out.'];
                }

                $exitTime = now();
                $overstay = $lockedBooking->calculateOverstay($exitTime);
                $newTotal = round((float) $lockedBooking->total_amount + $overstay['amount'], 2);

                $lockedBooking->update([
                    'status' => 'completed',
                    'payment_status' => 'paid',
                    'exit_at' => $exitTime,
                    'overstay_minutes' => $overstay['minutes'],
                    'overstay_amount' => $overstay['amount'],
                    'total_amount' => $newTotal,
                ]);

                SlotAvailabilityUpdated::forSlot($lockedBooking->slot, 'available', 'checked_out');

                $admins = User::query()
                    ->where('role', 'admin')
                    ->orWhere(function (Builder $q) use ($lockedBooking): void {
                        $q->whereIn('role', ['operator', 'staff'])
                            ->where('assigned_location_id', $lockedBooking->slot?->parking_location_id);
                    })
                    ->get();

                if ($admins->isNotEmpty()) {
                    Notification::send($admins, new AdminOperationalNotification(
                        title: 'Vehicle Check-out',
                        message: "Vehicle {$lockedBooking->vehicle?->registration} checked out from slot {$lockedBooking->slot?->code}.",
                        eventType: 'vehicle_exited',
                        url: route('admin.dashboard', ['location' => $lockedBooking->slot?->parking_location_id]),
                        meta: ['booking_id' => $lockedBooking->id, 'action' => 'check_out']
                    ));
                }

                $msg = "Vehicle {$lockedBooking->vehicle?->registration} checked out successfully.";
                if ($overstay['amount'] > 0) {
                    $msg .= " Overstay duration: {$overstay['minutes']} min. Extra charge: ₹".number_format($overstay['amount'], 2).' applied.';
                }

                return ['success' => true, 'message' => $msg];
            }

            return ['success' => false, 'message' => 'Unknown action.'];
        });

        if (! $result['success']) {
            return back()->with('error', $result['message']);
        }

        return back()->with('success', $result['message']);
    }
}
