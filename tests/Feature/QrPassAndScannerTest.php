<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\ParkingLocation;
use App\Models\ParkingSlot;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\QrCodeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class QrPassAndScannerTest extends TestCase
{
    use RefreshDatabase;

    public function test_confirmed_booking_page_renders_qr_code_svg(): void
    {
        $customer = User::factory()->create();
        $location = ParkingLocation::factory()->create();
        $slot = ParkingSlot::factory()->create(['parking_location_id' => $location->id]);
        $vehicle = Vehicle::factory()->create(['user_id' => $customer->id]);

        $booking = Booking::factory()->create([
            'user_id' => $customer->id,
            'parking_slot_id' => $slot->id,
            'vehicle_id' => $vehicle->id,
            'status' => 'confirmed',
        ]);

        $response = $this->actingAs($customer)->get(route('bookings.show', $booking));

        $response->assertOk();
        $response->assertSee('DIGITAL QR PARKING PASS');
        $response->assertSee('<svg', false);
        $response->assertSee('Scan at facility entrance', false);
    }

    public function test_unconfirmed_holding_booking_does_not_render_qr_pass(): void
    {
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

        $response = $this->actingAs($customer)->get(route('bookings.show', $booking));

        $response->assertOk();
        $response->assertDontSee('DIGITAL QR PARKING PASS');
    }

    public function test_staff_can_access_scanner_view(): void
    {
        $location = ParkingLocation::factory()->create(['name' => 'Metro Gate 1']);
        $staff = User::factory()->create([
            'role' => 'staff',
            'assigned_location_id' => $location->id,
        ]);

        $response = $this->actingAs($staff)->get(route('admin.scanner'));

        $response->assertOk();
        $response->assertSee('QR Pass Verification');
        $response->assertSee('Metro Gate 1');
    }

    public function test_customer_cannot_access_scanner_view(): void
    {
        $customer = User::factory()->create(['role' => 'customer']);

        $response = $this->actingAs($customer)->get(route('admin.scanner'));

        $response->assertForbidden();
    }

    public function test_scanner_verifies_valid_booking_pass(): void
    {
        $location = ParkingLocation::factory()->create(['name' => 'City Square']);
        $staff = User::factory()->create([
            'role' => 'staff',
            'assigned_location_id' => $location->id,
        ]);

        $slot = ParkingSlot::factory()->create(['parking_location_id' => $location->id, 'code' => 'C10']);
        $driver = User::factory()->create(['name' => 'Priya Patel']);
        $vehicle = Vehicle::factory()->create(['user_id' => $driver->id, 'registration' => 'WB01AB5555']);

        $booking = Booking::factory()->create([
            'user_id' => $driver->id,
            'parking_slot_id' => $slot->id,
            'vehicle_id' => $vehicle->id,
            'status' => 'confirmed',
            'starts_at' => now()->addMinutes(15),
            'ends_at' => now()->addMinutes(135),
        ]);

        $response = $this->actingAs($staff)->postJson(route('admin.scanner.verify'), [
            'code' => $booking->reference,
        ]);

        $response->assertOk();
        $response->assertJson([
            'valid' => true,
            'booking' => [
                'reference' => $booking->reference,
                'driver_name' => 'Priya Patel',
                'vehicle_registration' => 'WB01AB5555',
                'slot_code' => 'C10',
                'location_name' => 'City Square',
            ],
            'checks' => [
                'booking_exists' => true,
                'payment_valid' => true,
                'facility_match' => true,
                'vehicle_valid' => true,
                'timing_valid' => true,
            ],
            'actions' => [
                'can_check_in' => true,
                'can_check_out' => false,
            ],
        ]);
    }

    public function test_scanner_verifies_json_qr_payload(): void
    {
        $location = ParkingLocation::factory()->create();
        $staff = User::factory()->create([
            'role' => 'staff',
            'assigned_location_id' => $location->id,
        ]);

        $slot = ParkingSlot::factory()->create(['parking_location_id' => $location->id]);
        $booking = Booking::factory()->create([
            'parking_slot_id' => $slot->id,
            'status' => 'confirmed',
            'starts_at' => now()->addMinutes(10),
            'ends_at' => now()->addMinutes(70),
        ]);

        $qrService = app(QrCodeService::class);
        $payload = $qrService->payload($booking);

        $response = $this->actingAs($staff)->postJson(route('admin.scanner.verify'), [
            'code' => $payload,
        ]);

        $response->assertOk();
        $response->assertJsonPath('booking.reference', $booking->reference);
        $response->assertJsonPath('checks.signature_valid', true);
        $response->assertJsonPath('actions.can_check_in', true);
    }

    public function test_scanner_rejects_facility_mismatch_for_staff(): void
    {
        $location1 = ParkingLocation::factory()->create(['name' => 'Facility Alpha']);
        $location2 = ParkingLocation::factory()->create(['name' => 'Facility Beta']);

        $staffAtBeta = User::factory()->create([
            'role' => 'staff',
            'assigned_location_id' => $location2->id,
        ]);

        $slotAtAlpha = ParkingSlot::factory()->create(['parking_location_id' => $location1->id]);
        $bookingAtAlpha = Booking::factory()->create([
            'parking_slot_id' => $slotAtAlpha->id,
            'status' => 'confirmed',
            'starts_at' => now()->addMinutes(15),
            'ends_at' => now()->addMinutes(75),
        ]);

        $response = $this->actingAs($staffAtBeta)->postJson(route('admin.scanner.verify'), [
            'code' => $bookingAtAlpha->reference,
        ]);

        $response->assertOk();
        $response->assertJsonPath('valid', false);
        $response->assertJsonPath('checks.facility_match', false);
        $response->assertJsonPath('actions.can_check_in', false);
        $this->assertStringContainsString('Facility mismatch', $response->json('message'));
    }

    public function test_super_admin_can_verify_pass_from_any_facility(): void
    {
        $superAdmin = User::factory()->create(['role' => 'admin']);
        $location = ParkingLocation::factory()->create();
        $slot = ParkingSlot::factory()->create(['parking_location_id' => $location->id]);

        $booking = Booking::factory()->create([
            'parking_slot_id' => $slot->id,
            'status' => 'confirmed',
            'starts_at' => now()->addMinutes(20),
            'ends_at' => now()->addMinutes(80),
        ]);

        $response = $this->actingAs($superAdmin)->postJson(route('admin.scanner.verify'), [
            'code' => $booking->reference,
        ]);

        $response->assertOk();
        $response->assertJsonPath('checks.facility_match', true);
        $response->assertJsonPath('actions.can_check_in', true);
    }

    public function test_scanner_process_can_check_in_vehicle(): void
    {
        $location = ParkingLocation::factory()->create();
        $staff = User::factory()->create([
            'role' => 'staff',
            'assigned_location_id' => $location->id,
        ]);

        $slot = ParkingSlot::factory()->create(['parking_location_id' => $location->id]);
        $booking = Booking::factory()->create([
            'parking_slot_id' => $slot->id,
            'status' => 'confirmed',
            'starts_at' => now()->addMinutes(10),
            'ends_at' => now()->addMinutes(70),
        ]);

        $response = $this->actingAs($staff)->postJson(route('admin.scanner.process'), [
            'booking_id' => $booking->id,
            'action' => 'check_in',
        ]);

        $response->assertOk();
        $response->assertJsonPath('success', true);
        $response->assertJsonPath('status', 'checked_in');

        $this->assertEquals('checked_in', $booking->fresh()->status);
        $this->assertNotNull($booking->fresh()->entry_at);
    }

    public function test_scanner_process_can_check_out_vehicle(): void
    {
        $location = ParkingLocation::factory()->create();
        $staff = User::factory()->create([
            'role' => 'staff',
            'assigned_location_id' => $location->id,
        ]);

        $slot = ParkingSlot::factory()->create(['parking_location_id' => $location->id]);
        $booking = Booking::factory()->create([
            'parking_slot_id' => $slot->id,
            'status' => 'checked_in',
            'starts_at' => now()->subMinutes(60),
            'ends_at' => now()->addMinutes(60),
            'entry_at' => now()->subMinutes(60),
        ]);

        $response = $this->actingAs($staff)->postJson(route('admin.scanner.process'), [
            'booking_id' => $booking->id,
            'action' => 'check_out',
        ]);

        $response->assertOk();
        $response->assertJsonPath('success', true);
        $response->assertJsonPath('status', 'completed');

        $this->assertEquals('completed', $booking->fresh()->status);
        $this->assertNotNull($booking->fresh()->exit_at);
    }

    public function test_scanner_process_rejects_unauthorized_facility(): void
    {
        $location1 = ParkingLocation::factory()->create();
        $location2 = ParkingLocation::factory()->create();

        $staffAtLoc2 = User::factory()->create([
            'role' => 'staff',
            'assigned_location_id' => $location2->id,
        ]);

        $slotAtLoc1 = ParkingSlot::factory()->create(['parking_location_id' => $location1->id]);
        $bookingAtLoc1 = Booking::factory()->create([
            'parking_slot_id' => $slotAtLoc1->id,
            'status' => 'confirmed',
            'starts_at' => now()->addMinutes(10),
            'ends_at' => now()->addMinutes(70),
        ]);

        $response = $this->actingAs($staffAtLoc2)->postJson(route('admin.scanner.process'), [
            'booking_id' => $bookingAtLoc1->id,
            'action' => 'check_in',
        ]);

        $response->assertForbidden();
        $this->assertEquals('confirmed', $bookingAtLoc1->fresh()->status);
    }
}
