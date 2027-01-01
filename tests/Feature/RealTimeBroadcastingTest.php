<?php

namespace Tests\Feature;

use App\Events\SlotAvailabilityUpdated;
use App\Models\Booking;
use App\Models\ParkingLocation;
use App\Models\ParkingSlot;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class RealTimeBroadcastingTest extends TestCase
{
    use RefreshDatabase;

    public function test_holding_slot_dispatches_slot_availability_updated_event(): void
    {
        Carbon::setTestNow(now()->setTime(10, 0));
        Event::fake([SlotAvailabilityUpdated::class]);

        $customer = User::factory()->create();
        $location = ParkingLocation::factory()->create(['opens_at' => '06:00:00', 'closes_at' => '23:00:00']);
        $slot = ParkingSlot::factory()->create(['parking_location_id' => $location->id, 'status' => 'available']);
        $vehicle = Vehicle::factory()->create(['user_id' => $customer->id]);

        $this->actingAs($customer)->post(route('bookings.hold'), [
            'parking_slot_id' => $slot->id,
            'vehicle_id' => $vehicle->id,
            'starts_at' => now()->addHour()->format('Y-m-d\TH:i'),
            'duration' => 2,
        ]);

        Event::assertDispatched(SlotAvailabilityUpdated::class, function ($event) use ($slot, $location): bool {
            return $event->locationId === $location->id
                && $event->slotId === $slot->id
                && $event->state === 'reserved'
                && $event->action === 'held';
        });
    }

    public function test_paying_and_confirming_slot_dispatches_slot_availability_updated_event(): void
    {
        Event::fake([SlotAvailabilityUpdated::class]);

        $customer = User::factory()->create();
        $location = ParkingLocation::factory()->create();
        $slot = ParkingSlot::factory()->create(['parking_location_id' => $location->id]);
        $vehicle = Vehicle::factory()->create(['user_id' => $customer->id]);

        $booking = Booking::factory()->create([
            'user_id' => $customer->id,
            'parking_slot_id' => $slot->id,
            'vehicle_id' => $vehicle->id,
            'status' => 'holding',
            'hold_expires_at' => now()->addMinutes(4),
        ]);

        $this->actingAs($customer)->post(route('bookings.pay', $booking), [
            'payment_method' => 'sandbox_upi',
        ]);

        Event::assertDispatched(SlotAvailabilityUpdated::class, function ($event) use ($slot, $location): bool {
            return $event->locationId === $location->id
                && $event->slotId === $slot->id
                && $event->state === 'reserved'
                && $event->action === 'confirmed';
        });
    }

    public function test_cancelling_booking_dispatches_slot_availability_updated_event(): void
    {
        Event::fake([SlotAvailabilityUpdated::class]);

        $customer = User::factory()->create();
        $location = ParkingLocation::factory()->create();
        $slot = ParkingSlot::factory()->create(['parking_location_id' => $location->id]);

        $booking = Booking::factory()->create([
            'user_id' => $customer->id,
            'parking_slot_id' => $slot->id,
            'status' => 'confirmed',
            'starts_at' => now()->addHours(3),
            'ends_at' => now()->addHours(5),
        ]);

        $this->actingAs($customer)->post(route('bookings.cancel', $booking));

        Event::assertDispatched(SlotAvailabilityUpdated::class, function ($event) use ($slot): bool {
            return $event->slotId === $slot->id
                && $event->state === 'available'
                && $event->action === 'cancelled';
        });
    }

    public function test_checking_in_vehicle_dispatches_slot_availability_updated_event(): void
    {
        Event::fake([SlotAvailabilityUpdated::class]);

        $location = ParkingLocation::factory()->create();
        $slot = ParkingSlot::factory()->create(['parking_location_id' => $location->id]);
        $staff = User::factory()->create(['role' => 'staff', 'assigned_location_id' => $location->id]);

        $booking = Booking::factory()->create([
            'parking_slot_id' => $slot->id,
            'status' => 'confirmed',
            'starts_at' => now()->addMinutes(10),
            'ends_at' => now()->addMinutes(70),
        ]);

        $this->actingAs($staff)->patch(route('admin.bookings.update', $booking), [
            'action' => 'check_in',
        ]);

        Event::assertDispatched(SlotAvailabilityUpdated::class, function ($event) use ($slot): bool {
            return $event->slotId === $slot->id
                && $event->state === 'occupied'
                && $event->action === 'checked_in';
        });
    }

    public function test_checking_out_vehicle_dispatches_slot_availability_updated_event(): void
    {
        Event::fake([SlotAvailabilityUpdated::class]);

        $location = ParkingLocation::factory()->create();
        $slot = ParkingSlot::factory()->create(['parking_location_id' => $location->id]);
        $staff = User::factory()->create(['role' => 'staff', 'assigned_location_id' => $location->id]);

        $booking = Booking::factory()->create([
            'parking_slot_id' => $slot->id,
            'status' => 'checked_in',
            'starts_at' => now()->subHour(),
            'ends_at' => now()->addHour(),
            'entry_at' => now()->subHour(),
        ]);

        $this->actingAs($staff)->patch(route('admin.bookings.update', $booking), [
            'action' => 'check_out',
        ]);

        Event::assertDispatched(SlotAvailabilityUpdated::class, function ($event) use ($slot): bool {
            return $event->slotId === $slot->id
                && $event->state === 'available'
                && $event->action === 'checked_out';
        });
    }

    public function test_updating_slot_status_dispatches_slot_availability_updated_event(): void
    {
        Event::fake([SlotAvailabilityUpdated::class]);

        $location = ParkingLocation::factory()->create();
        $slot = ParkingSlot::factory()->create(['parking_location_id' => $location->id, 'status' => 'available']);
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->patch(route('admin.slots.update', $slot), [
            'status' => 'maintenance',
        ]);

        Event::assertDispatched(SlotAvailabilityUpdated::class, function ($event) use ($slot): bool {
            return $event->slotId === $slot->id
                && $event->state === 'maintenance'
                && $event->action === 'status_updated';
        });
    }

    public function test_releasing_expired_holds_dispatches_slot_availability_updated_event(): void
    {
        Event::fake([SlotAvailabilityUpdated::class]);

        $location = ParkingLocation::factory()->create();
        $slot = ParkingSlot::factory()->create(['parking_location_id' => $location->id]);

        Booking::factory()->create([
            'parking_slot_id' => $slot->id,
            'status' => 'holding',
            'hold_expires_at' => now()->subMinutes(6),
        ]);

        Booking::releaseExpiredHolds();

        Event::assertDispatched(SlotAvailabilityUpdated::class, function ($event) use ($slot): bool {
            return $event->slotId === $slot->id
                && $event->state === 'available'
                && $event->action === 'released';
        });
    }

    public function test_event_broadcast_channels_and_payload_structure(): void
    {
        $event = new SlotAvailabilityUpdated(
            locationId: 42,
            slotId: 101,
            slotCode: 'A05',
            state: 'occupied',
            action: 'checked_in',
            availableCount: 15
        );

        $channels = $event->broadcastOn();
        $this->assertCount(2, $channels);
        $this->assertEquals('parking.42', $channels[0]->name);
        $this->assertEquals('parking.all', $channels[1]->name);

        $this->assertEquals('slot.updated', $event->broadcastAs());

        $payload = $event->broadcastWith();
        $this->assertEquals(42, $payload['location_id']);
        $this->assertEquals(101, $payload['slot_id']);
        $this->assertEquals('A05', $payload['slot_code']);
        $this->assertEquals('occupied', $payload['state']);
        $this->assertEquals('checked_in', $payload['action']);
        $this->assertEquals(15, $payload['available_count']);
        $this->assertNotNull($payload['updated_at']);
    }
}
