<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\ParkingLocation;
use App\Models\ParkingSlot;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BillingPaymentAndRefundTest extends TestCase
{
    use RefreshDatabase;

    public function test_online_payment_in_sandbox_mode_confirms_booking_and_records_transaction_id(): void
    {
        $customer = User::factory()->create();
        $location = ParkingLocation::factory()->create(['hourly_rate' => 50.00]);
        $slot = ParkingSlot::factory()->create(['parking_location_id' => $location->id]);
        $vehicle = Vehicle::factory()->create(['user_id' => $customer->id]);

        $booking = Booking::factory()->create([
            'user_id' => $customer->id,
            'parking_slot_id' => $slot->id,
            'vehicle_id' => $vehicle->id,
            'total_amount' => 100.00,
            'status' => 'holding',
            'payment_status' => 'unpaid',
            'hold_expires_at' => now()->addMinutes(4),
        ]);

        $response = $this->actingAs($customer)->post(route('bookings.pay', $booking), [
            'payment_method' => 'sandbox_upi',
        ]);

        $response->assertRedirect(route('bookings.show', $booking));
        $response->assertSessionHas('success');

        $fresh = $booking->fresh();
        $this->assertEquals('confirmed', $fresh->status);
        $this->assertEquals('paid', $fresh->payment_status);
        $this->assertEquals('sandbox_upi', $fresh->payment_method);
        $this->assertNotNull($fresh->transaction_id);
        $this->assertStringStartsWith('TXN-SB-', $fresh->transaction_id);
        $this->assertNull($fresh->hold_expires_at);
    }

    public function test_duplicate_payment_is_prevented_if_already_paid(): void
    {
        $customer = User::factory()->create();
        $booking = Booking::factory()->create([
            'user_id' => $customer->id,
            'status' => 'confirmed',
            'payment_status' => 'paid',
            'transaction_id' => 'TXN-SB-ORIGINAL',
            'hold_expires_at' => null,
        ]);

        $response = $this->actingAs($customer)->post(route('bookings.pay', $booking), [
            'payment_method' => 'sandbox_card',
        ]);

        $response->assertSessionHas('error');
        $this->assertStringContainsString('already been processed', session('error'));
        $this->assertEquals('TXN-SB-ORIGINAL', $booking->fresh()->transaction_id);
    }

    public function test_payment_fails_when_simulated_failure_is_requested(): void
    {
        $customer = User::factory()->create();
        $booking = Booking::factory()->create([
            'user_id' => $customer->id,
            'status' => 'holding',
            'payment_status' => 'unpaid',
            'hold_expires_at' => now()->addMinutes(4),
        ]);

        $response = $this->actingAs($customer)->post(route('bookings.pay', $booking), [
            'payment_method' => 'sandbox_card',
            'simulate_failure' => '1',
        ]);

        $response->assertSessionHas('error');
        $this->assertStringContainsString('declined by gateway simulation', session('error'));

        $fresh = $booking->fresh();
        $this->assertEquals('holding', $fresh->status);
        $this->assertEquals('unpaid', $fresh->payment_status);
    }

    public function test_payment_rejected_if_5_minute_hold_has_expired(): void
    {
        $customer = User::factory()->create();
        $booking = Booking::factory()->create([
            'user_id' => $customer->id,
            'status' => 'holding',
            'payment_status' => 'unpaid',
            'hold_expires_at' => now()->subMinute(),
        ]);

        $response = $this->actingAs($customer)->post(route('bookings.pay', $booking), [
            'payment_method' => 'sandbox_upi',
        ]);

        $response->assertSessionHas('error');
        $this->assertStringContainsString('expired', session('error'));
        $this->assertEquals('unpaid', $booking->fresh()->payment_status);
    }

    public function test_cancellation_more_than_two_hours_before_entry_gives_100_percent_refund(): void
    {
        $customer = User::factory()->create();
        $booking = Booking::factory()->create([
            'user_id' => $customer->id,
            'status' => 'confirmed',
            'payment_status' => 'paid',
            'total_amount' => 120.00,
            'starts_at' => now()->addHours(3),
            'ends_at' => now()->addHours(5),
        ]);

        $response = $this->actingAs($customer)->post(route('bookings.cancel', $booking));

        $response->assertRedirect(route('bookings.index'));
        $fresh = $booking->fresh();
        $this->assertEquals('cancelled', $fresh->status);
        $this->assertEquals('refunded', $fresh->payment_status);
        $this->assertEquals(120.00, (float) $fresh->refund_amount);
    }

    public function test_cancellation_one_to_two_hours_before_entry_gives_50_percent_refund(): void
    {
        $customer = User::factory()->create();
        $booking = Booking::factory()->create([
            'user_id' => $customer->id,
            'status' => 'confirmed',
            'payment_status' => 'paid',
            'total_amount' => 100.00,
            'starts_at' => now()->addMinutes(90), // 1.5 hours
            'ends_at' => now()->addMinutes(210),
        ]);

        $response = $this->actingAs($customer)->post(route('bookings.cancel', $booking));

        $response->assertRedirect(route('bookings.index'));
        $fresh = $booking->fresh();
        $this->assertEquals('cancelled', $fresh->status);
        $this->assertEquals('partially_refunded', $fresh->payment_status);
        $this->assertEquals(50.00, (float) $fresh->refund_amount);
    }

    public function test_cancellation_less_than_one_hour_before_entry_gives_zero_refund(): void
    {
        $customer = User::factory()->create();
        $booking = Booking::factory()->create([
            'user_id' => $customer->id,
            'status' => 'confirmed',
            'payment_status' => 'paid',
            'total_amount' => 80.00,
            'starts_at' => now()->addMinutes(45), // 45 minutes
            'ends_at' => now()->addMinutes(165),
        ]);

        $response = $this->actingAs($customer)->post(route('bookings.cancel', $booking));

        $response->assertRedirect(route('bookings.index'));
        $fresh = $booking->fresh();
        $this->assertEquals('cancelled', $fresh->status);
        $this->assertEquals('paid_no_refund', $fresh->payment_status);
        $this->assertEquals(0.00, (float) $fresh->refund_amount);
    }

    public function test_cancellation_after_scheduled_start_time_is_blocked(): void
    {
        $customer = User::factory()->create();
        $booking = Booking::factory()->create([
            'user_id' => $customer->id,
            'status' => 'confirmed',
            'starts_at' => now()->subMinutes(10),
            'ends_at' => now()->addHours(2),
        ]);

        $response = $this->actingAs($customer)->post(route('bookings.cancel', $booking));

        $response->assertSessionHas('error');
        $this->assertEquals('confirmed', $booking->fresh()->status);
    }

    public function test_overstay_calculation_charges_proportional_15_minute_blocks(): void
    {
        $location = ParkingLocation::factory()->create(['hourly_rate' => 40.00]);
        $slot = ParkingSlot::factory()->create(['parking_location_id' => $location->id]);
        $staff = User::factory()->create(['role' => 'staff', 'assigned_location_id' => $location->id]);

        // Scheduled 2 hours, ended 20 minutes ago (i.e. 20 minutes overstay)
        // Rate is 40/hr. 20 minutes overstay -> rounded up to 30 minutes -> (30/60) * 40 = 20.00
        $booking = Booking::factory()->create([
            'parking_slot_id' => $slot->id,
            'status' => 'checked_in',
            'hourly_rate' => 40.00,
            'total_amount' => 80.00,
            'starts_at' => now()->subHours(2)->subMinutes(20),
            'ends_at' => now()->subMinutes(20),
            'entry_at' => now()->subHours(2)->subMinutes(20),
        ]);

        $response = $this->actingAs($staff)->patch(route('admin.bookings.update', $booking), [
            'action' => 'check_out',
        ]);

        $response->assertSessionHas('success');
        $this->assertStringContainsString('Overstay duration', session('success'));

        $fresh = $booking->fresh();
        $this->assertEquals('completed', $fresh->status);
        $this->assertGreaterThanOrEqual(20, $fresh->overstay_minutes);
        $this->assertEquals(20.00, (float) $fresh->overstay_amount);
        $this->assertEquals(100.00, (float) $fresh->total_amount);
    }

    public function test_checkout_with_no_overstay_has_zero_overstay_charge(): void
    {
        $location = ParkingLocation::factory()->create(['hourly_rate' => 40.00]);
        $slot = ParkingSlot::factory()->create(['parking_location_id' => $location->id]);
        $staff = User::factory()->create(['role' => 'staff', 'assigned_location_id' => $location->id]);

        // Checking out early (1 hour remaining)
        $booking = Booking::factory()->create([
            'parking_slot_id' => $slot->id,
            'status' => 'checked_in',
            'hourly_rate' => 40.00,
            'total_amount' => 80.00,
            'starts_at' => now()->subHour(),
            'ends_at' => now()->addHour(),
            'entry_at' => now()->subHour(),
        ]);

        $response = $this->actingAs($staff)->patch(route('admin.bookings.update', $booking), [
            'action' => 'check_out',
        ]);

        $response->assertSessionHas('success');
        $fresh = $booking->fresh();
        $this->assertEquals('completed', $fresh->status);
        $this->assertEquals(0, $fresh->overstay_minutes);
        $this->assertEquals(0.00, (float) $fresh->overstay_amount);
        $this->assertEquals(80.00, (float) $fresh->total_amount);
    }

    public function test_release_expired_holds_command_and_method_frees_abandoned_holds(): void
    {
        $slot = ParkingSlot::factory()->create();

        // Expired hold (6 minutes ago)
        $expired = Booking::factory()->create([
            'parking_slot_id' => $slot->id,
            'status' => 'holding',
            'hold_expires_at' => now()->subMinutes(6),
        ]);

        // Active hold (expires in 4 minutes)
        $active = Booking::factory()->create([
            'parking_slot_id' => $slot->id,
            'status' => 'holding',
            'hold_expires_at' => now()->addMinutes(4),
        ]);

        $this->artisan('parking:release-expired-holds')
            ->expectsOutput('Successfully released 1 expired parking hold(s).')
            ->assertExitCode(0);

        $this->assertEquals('expired', $expired->fresh()->status);
        $this->assertNull($expired->fresh()->hold_expires_at);

        $this->assertEquals('holding', $active->fresh()->status);
        $this->assertNotNull($active->fresh()->hold_expires_at);
    }
}
