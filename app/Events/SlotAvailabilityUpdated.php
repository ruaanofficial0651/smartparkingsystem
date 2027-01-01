<?php

namespace App\Events;

use App\Models\Booking;
use App\Models\ParkingSlot;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class SlotAvailabilityUpdated implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    /**
     * Create a new event instance.
     *
     * @param  string  $state  available|reserved|occupied|maintenance|blocked
     * @param  string  $action  held|confirmed|cancelled|released|checked_in|checked_out|status_updated
     */
    public function __construct(
        public int $locationId,
        public int $slotId,
        public string $slotCode,
        public string $state,
        public string $action,
        public int $availableCount,
        public ?string $updatedAt = null
    ) {
        $this->updatedAt = $updatedAt ?? now()->toIso8601String();
    }

    /**
     * Get the channels the event should broadcast on.
     *
     * @return array<int, Channel>
     */
    public function broadcastOn(): array
    {
        return [
            new Channel('parking.'.$this->locationId),
            new Channel('parking.all'),
        ];
    }

    /**
     * The event's broadcast name.
     */
    public function broadcastAs(): string
    {
        return 'slot.updated';
    }

    /**
     * Get the data to broadcast.
     *
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'location_id' => $this->locationId,
            'slot_id' => $this->slotId,
            'slot_code' => $this->slotCode,
            'state' => $this->state,
            'action' => $this->action,
            'available_count' => $this->availableCount,
            'updated_at' => $this->updatedAt,
        ];
    }

    /**
     * Helper to dispatch the event from a slot and action.
     */
    public static function forSlot(ParkingSlot $slot, string $state, string $action): void
    {
        $slot->loadMissing('location.slots');
        $location = $slot->location;

        if (! $location) {
            return;
        }

        $activeUnavailableIds = Booking::query()
            ->whereIn('parking_slot_id', $location->slots->pluck('id'))
            ->where(function ($query): void {
                $query->where('status', 'checked_in')
                    ->orWhere(function ($reservationQuery): void {
                        $reservationQuery->where('status', 'confirmed')
                            ->where('starts_at', '<=', now()->addHour())
                            ->where('ends_at', '>', now());
                    })
                    ->orWhere(function ($holdQuery): void {
                        $holdQuery->where('status', 'holding')
                            ->where('hold_expires_at', '>', now())
                            ->where('starts_at', '<=', now()->addHour())
                            ->where('ends_at', '>', now());
                    });
            })
            ->pluck('parking_slot_id')
            ->all();

        $availableCount = $location->slots
            ->where('status', 'available')
            ->whereNotIn('id', $activeUnavailableIds)
            ->count();

        event(new self(
            locationId: $location->id,
            slotId: $slot->id,
            slotCode: $slot->code,
            state: $state,
            action: $action,
            availableCount: $availableCount
        ));
    }
}
