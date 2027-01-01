<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\ParkingLocation;
use App\Models\ParkingSlot;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RoleScopingAndSlotManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_super_admin_can_view_all_facilities_and_switch_locations(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $location1 = ParkingLocation::factory()->create(['name' => 'Plaza North']);
        $location2 = ParkingLocation::factory()->create(['name' => 'Plaza South']);

        $response = $this->actingAs($admin)->get(route('admin.dashboard', ['location' => $location2->id]));

        $response->assertOk();
        $response->assertSee('Plaza South');
        $response->assertSee('Plaza North');
    }

    public function test_staff_with_assigned_facility_only_sees_their_assigned_facility(): void
    {
        $location1 = ParkingLocation::factory()->create(['name' => 'Downtown Central']);
        $location2 = ParkingLocation::factory()->create(['name' => 'Airport Express']);

        $staff = User::factory()->create([
            'role' => 'staff',
            'assigned_location_id' => $location1->id,
        ]);

        $response = $this->actingAs($staff)->get(route('admin.dashboard'));

        $response->assertOk();
        $response->assertSee('Downtown Central');
        $response->assertDontSee('Airport Express');
    }

    public function test_staff_without_assigned_facility_cannot_access_operations(): void
    {
        $staff = User::factory()->create([
            'role' => 'staff',
            'assigned_location_id' => null,
        ]);

        $response = $this->actingAs($staff)->get(route('admin.dashboard'));

        $response->assertForbidden();
    }

    public function test_staff_cannot_switch_to_another_facility_via_query_parameter(): void
    {
        $location1 = ParkingLocation::factory()->create(['name' => 'Downtown Central']);
        $location2 = ParkingLocation::factory()->create(['name' => 'Airport Express']);

        $staff = User::factory()->create([
            'role' => 'staff',
            'assigned_location_id' => $location1->id,
        ]);

        // Attempt to pass another location ID
        $response = $this->actingAs($staff)->get(route('admin.dashboard', ['location' => $location2->id]));

        $response->assertOk();
        // Server forces the view to only show their assigned facility
        $response->assertSee('Downtown Central');
        $response->assertDontSee('Airport Express');
    }

    public function test_staff_cannot_update_slot_belonging_to_another_facility(): void
    {
        $location1 = ParkingLocation::factory()->create();
        $location2 = ParkingLocation::factory()->create();
        $slot2 = ParkingSlot::factory()->create(['parking_location_id' => $location2->id]);

        $staff = User::factory()->create([
            'role' => 'staff',
            'assigned_location_id' => $location1->id,
        ]);

        $response = $this->actingAs($staff)->patch(route('admin.slots.update', $slot2), [
            'status' => 'maintenance',
        ]);

        $response->assertForbidden();
        $this->assertEquals('available', $slot2->fresh()->status);
    }

    public function test_staff_can_update_slot_for_their_assigned_facility(): void
    {
        $location = ParkingLocation::factory()->create();
        $slot = ParkingSlot::factory()->create([
            'parking_location_id' => $location->id,
            'status' => 'available',
        ]);

        $staff = User::factory()->create([
            'role' => 'staff',
            'assigned_location_id' => $location->id,
        ]);

        $response = $this->actingAs($staff)->patch(route('admin.slots.update', $slot), [
            'status' => 'blocked',
            'floor' => 'Level 2',
            'zone' => 'VIP Section',
            'slot_type' => 'vip',
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('success');

        $this->assertEquals('blocked', $slot->fresh()->status);
        $this->assertEquals('Level 2', $slot->fresh()->floor);
        $this->assertEquals('VIP Section', $slot->fresh()->zone);
        $this->assertEquals('vip', $slot->fresh()->slot_type);
    }

    public function test_slot_with_active_booking_cannot_be_set_to_maintenance_or_blocked(): void
    {
        $location = ParkingLocation::factory()->create();
        $slot = ParkingSlot::factory()->create([
            'parking_location_id' => $location->id,
            'status' => 'available',
        ]);

        Booking::factory()->create([
            'parking_slot_id' => $slot->id,
            'status' => 'checked_in',
            'starts_at' => now()->subMinutes(30),
            'ends_at' => now()->addMinutes(90),
        ]);

        $admin = User::factory()->create(['role' => 'admin']);

        $response = $this->actingAs($admin)->patch(route('admin.slots.update', $slot), [
            'status' => 'blocked',
        ]);

        $response->assertSessionHas('error');
        $this->assertEquals('available', $slot->fresh()->status);
    }

    public function test_staff_can_add_slot_to_their_assigned_facility(): void
    {
        $location = ParkingLocation::factory()->create();
        $staff = User::factory()->create([
            'role' => 'staff',
            'assigned_location_id' => $location->id,
        ]);

        $response = $this->actingAs($staff)->post(route('admin.slots.store'), [
            'parking_location_id' => $location->id,
            'code' => 'B01',
            'floor' => 'Level 1',
            'zone' => 'EV Zone',
            'vehicle_type' => 'car',
            'slot_type' => 'ev',
            'is_ev' => '1',
            'charging_rate' => '22 kW AC',
            'charging_cost_per_hour' => '60.00',
        ]);

        $response->assertSessionHas('success');
        $this->assertDatabaseHas('parking_slots', [
            'parking_location_id' => $location->id,
            'code' => 'B01',
            'slot_type' => 'ev',
            'is_ev' => true,
            'charging_rate' => '22 kW AC',
        ]);
    }

    public function test_staff_cannot_add_slot_to_another_facility(): void
    {
        $location1 = ParkingLocation::factory()->create();
        $location2 = ParkingLocation::factory()->create();
        $staff = User::factory()->create([
            'role' => 'staff',
            'assigned_location_id' => $location1->id,
        ]);

        $response = $this->actingAs($staff)->post(route('admin.slots.store'), [
            'parking_location_id' => $location2->id,
            'code' => 'B99',
            'floor' => 'Ground',
            'zone' => 'General',
            'vehicle_type' => 'any',
            'slot_type' => 'regular',
        ]);

        $response->assertForbidden();
        $this->assertDatabaseMissing('parking_slots', [
            'parking_location_id' => $location2->id,
            'code' => 'B99',
        ]);
    }

    public function test_staff_cannot_check_in_booking_from_another_facility(): void
    {
        $location1 = ParkingLocation::factory()->create();
        $location2 = ParkingLocation::factory()->create();
        $slot2 = ParkingSlot::factory()->create(['parking_location_id' => $location2->id]);
        $booking2 = Booking::factory()->create([
            'parking_slot_id' => $slot2->id,
            'status' => 'confirmed',
            'starts_at' => now()->addMinutes(10),
            'ends_at' => now()->addMinutes(70),
        ]);

        $staff = User::factory()->create([
            'role' => 'staff',
            'assigned_location_id' => $location1->id,
        ]);

        $response = $this->actingAs($staff)->patch(route('admin.bookings.update', $booking2), [
            'action' => 'check_in',
        ]);

        $response->assertForbidden();
        $this->assertEquals('confirmed', $booking2->fresh()->status);
    }

    public function test_early_check_in_blocked_when_slot_is_currently_occupied_by_another_vehicle(): void
    {
        $location = ParkingLocation::factory()->create();
        $slot = ParkingSlot::factory()->create(['parking_location_id' => $location->id]);

        // Car 1 is currently checked in
        $activeBooking = Booking::factory()->create([
            'parking_slot_id' => $slot->id,
            'status' => 'checked_in',
            'starts_at' => now()->subMinutes(50),
            'ends_at' => now()->addMinutes(10),
            'entry_at' => now()->subMinutes(50),
        ]);

        // Driver 2 arrives 20 minutes early (scheduled in 20 minutes)
        $earlyBooking = Booking::factory()->create([
            'parking_slot_id' => $slot->id,
            'status' => 'confirmed',
            'starts_at' => now()->addMinutes(20),
            'ends_at' => now()->addMinutes(80),
        ]);

        $admin = User::factory()->create(['role' => 'admin']);

        // Early check-in attempt must fail because slot is occupied by Car 1
        $response = $this->actingAs($admin)->patch(route('admin.bookings.update', $earlyBooking), [
            'action' => 'check_in',
        ]);

        $response->assertSessionHas('error');
        $this->assertStringContainsString('currently occupied', session('error'));
        $this->assertEquals('confirmed', $earlyBooking->fresh()->status);
    }

    public function test_early_check_in_succeeds_once_occupying_vehicle_checks_out(): void
    {
        $location = ParkingLocation::factory()->create();
        $slot = ParkingSlot::factory()->create(['parking_location_id' => $location->id]);

        $activeBooking = Booking::factory()->create([
            'parking_slot_id' => $slot->id,
            'status' => 'checked_in',
            'starts_at' => now()->subMinutes(50),
            'ends_at' => now()->addMinutes(10),
            'entry_at' => now()->subMinutes(50),
        ]);

        $earlyBooking = Booking::factory()->create([
            'parking_slot_id' => $slot->id,
            'status' => 'confirmed',
            'starts_at' => now()->addMinutes(20),
            'ends_at' => now()->addMinutes(80),
        ]);

        $admin = User::factory()->create(['role' => 'admin']);

        // Step 1: Car 1 leaves and checks out
        $this->actingAs($admin)->patch(route('admin.bookings.update', $activeBooking), [
            'action' => 'check_out',
        ]);
        $this->assertEquals('completed', $activeBooking->fresh()->status);

        // Step 2: Now Driver 2 checks in early successfully
        $checkInResponse = $this->actingAs($admin)->patch(route('admin.bookings.update', $earlyBooking), [
            'action' => 'check_in',
        ]);

        $checkInResponse->assertSessionHas('success');
        $this->assertEquals('checked_in', $earlyBooking->fresh()->status);
        $this->assertNotNull($earlyBooking->fresh()->entry_at);
    }

    public function test_customer_cannot_access_management_endpoints(): void
    {
        $customer = User::factory()->create(['role' => 'customer']);
        $slot = ParkingSlot::factory()->create();

        $response = $this->actingAs($customer)->get(route('admin.dashboard'));
        $response->assertForbidden();

        $patchResponse = $this->actingAs($customer)->patch(route('admin.slots.update', $slot), [
            'status' => 'maintenance',
        ]);
        $patchResponse->assertForbidden();
    }

    public function test_blocked_slot_cannot_be_booked_by_customer(): void
    {
        $location = ParkingLocation::factory()->create(['opens_at' => '06:00:00', 'closes_at' => '23:00:00']);
        $blockedSlot = ParkingSlot::factory()->create([
            'parking_location_id' => $location->id,
            'status' => 'blocked',
        ]);

        $customer = User::factory()->create(['role' => 'customer']);
        $vehicle = Vehicle::factory()->create(['user_id' => $customer->id, 'type' => 'car']);

        $response = $this->actingAs($customer)->post(route('bookings.hold'), [
            'parking_slot_id' => $blockedSlot->id,
            'vehicle_id' => $vehicle->id,
            'starts_at' => now()->addHour()->format('Y-m-d\TH:i'),
            'duration' => 2,
        ]);

        // Attempting to hold a blocked slot fails with 404 / ModelNotFoundException
        $response->assertNotFound();
    }
}
