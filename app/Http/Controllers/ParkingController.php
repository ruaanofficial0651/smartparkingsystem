<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\ParkingLocation;
use App\Models\ParkingSlot;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class ParkingController extends Controller
{
    public function index(Request $request): View
    {
        Booking::releaseExpiredHolds();

        $values = $this->validatedSearch($request);
        [$startsAt, $endsAt] = $this->timeWindow($values);
        $search = trim((string) ($values['location'] ?? ''));
        $locations = ParkingLocation::query()
            ->where('is_active', true)
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $locationQuery) use ($search): void {
                    $locationQuery->where('name', 'like', '%'.$search.'%')
                        ->orWhere('city', 'like', '%'.$search.'%')
                        ->orWhere('address', 'like', '%'.$search.'%');
                });
            })
            ->with(['slots' => fn ($query) => $query->orderBy('code')])
            ->orderBy('name')
            ->get();

        $states = $this->slotStates($locations->flatMap(fn (ParkingLocation $location) => $location->slots), $startsAt, $endsAt);

        foreach ($locations as $location) {
            foreach ($location->slots as $slot) {
                $slot->setAttribute('live_state', $states->get($slot->id, 'available'));
            }
            $location->setAttribute('available_count', $location->slots->where('live_state', 'available')->count());
        }

        return view('parking.index', [
            'locations' => $locations,
            'search' => $search,
            'date' => $values['date'],
            'time' => $values['time'],
            'duration' => $values['duration'],
            'startsAt' => $startsAt,
            'endsAt' => $endsAt,
            'vehicles' => $request->user()?->vehicles()->orderBy('registration')->get() ?? collect(),
        ]);
    }

    public function availability(Request $request): JsonResponse
    {
        Booking::releaseExpiredHolds();

        $values = $this->validatedSearch($request);
        [$startsAt, $endsAt] = $this->timeWindow($values);
        $locations = ParkingLocation::query()
            ->where('is_active', true)
            ->with(['slots' => fn ($query) => $query->orderBy('code')])
            ->get();
        $states = $this->slotStates($locations->flatMap(fn (ParkingLocation $location) => $location->slots), $startsAt, $endsAt);
        $availability = $locations->map(function (ParkingLocation $location) use ($states): array {
            $slots = $location->slots->map(fn (ParkingSlot $slot): array => [
                'id' => $slot->id,
                'state' => $states->get($slot->id, 'available'),
            ]);

            return [
                'id' => $location->id,
                'available' => $slots->where('state', 'available')->count(),
                'slots' => $slots->values(),
            ];
        });

        return response()
            ->json(['locations' => $availability, 'updated_at' => now()->toIso8601String()])
            ->header('Cache-Control', 'no-store, private');
    }

    /** @return array{location: string|null, date: string, time: string, duration: int} */
    private function validatedSearch(Request $request): array
    {
        $defaultArrival = now()->addHour();
        $defaults = [
            'location' => null,
            'date' => $defaultArrival->format('Y-m-d'),
            'time' => $defaultArrival->format('H:i'),
            'duration' => 2,
        ];

        return validator(array_merge($defaults, $request->only(['location', 'date', 'time', 'duration'])), [
            'location' => ['nullable', 'string', 'max:120'],
            'date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'time' => ['required', 'date_format:H:i'],
            'duration' => ['required', 'integer', 'min:1', 'max:12'],
        ])->validate();
    }

    /** @param array{date: string, time: string, duration: int|string} $values
     * @return array{Carbon, Carbon}
     */
    private function timeWindow(array $values): array
    {
        $startsAt = Carbon::createFromFormat('Y-m-d H:i', $values['date'].' '.$values['time'], config('app.timezone'));

        return [$startsAt, $startsAt->copy()->addHours((int) $values['duration'])];
    }

    /** @param Collection<int, ParkingSlot> $slots
     * @return Collection<int, string>
     */
    private function slotStates(Collection $slots, Carbon $startsAt, Carbon $endsAt): Collection
    {
        if ($slots->isEmpty()) {
            return collect();
        }

        $bookings = Booking::query()
            ->whereIn('parking_slot_id', $slots->pluck('id'))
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
            ->get(['parking_slot_id', 'status'])
            ->groupBy('parking_slot_id');

        return $slots->mapWithKeys(function (ParkingSlot $slot) use ($bookings): array {
            $activeBookings = $bookings->get($slot->id, collect());
            $activeBooking = $activeBookings->firstWhere('status', 'checked_in') ?? $activeBookings->first();
            $state = in_array($slot->status, ['maintenance', 'blocked'], true)
                ? $slot->status
                : ($activeBooking?->status === 'checked_in' ? 'occupied' : ($activeBooking ? 'reserved' : 'available'));

            return [$slot->id => $state];
        });
    }
}
