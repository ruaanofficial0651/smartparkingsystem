<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\ParkingLocation;
use App\Models\ParkingSlot;
use App\Models\User;
use App\Models\Vehicle;
use App\Notifications\BookingCancelledNotification;
use App\Notifications\BookingConfirmedNotification;
use App\Services\AnalyticsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class NotificationAndAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    public function test_booking_confirmation_sends_notification_to_user_and_admin(): void
    {
        $customer = User::factory()->create();
        $admin = User::factory()->create(['role' => 'admin']);
        $location = ParkingLocation::factory()->create(['hourly_rate' => 50.00]);
        $slot = ParkingSlot::factory()->create(['parking_location_id' => $location->id, 'code' => 'A01']);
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

        // Customer receives database notification
        $this->assertEquals(1, $customer->notifications()->count());
        $notification = $customer->notifications()->first();
        $this->assertEquals('Booking Confirmed', $notification->data['title']);
        $this->assertEquals($booking->id, $notification->data['booking_id']);
        $this->assertStringContainsString('A01', $notification->data['message']);

        // Mail representation verification
        $instance = new BookingConfirmedNotification($booking->fresh());
        $mail = $instance->toMail($customer);
        $this->assertStringContainsString($booking->reference, $mail->subject);
        $this->assertStringContainsString('A01', $mail->introLines[0]);

        // Admin receives operational notification
        $adminNotifications = $admin->notifications()->get();
        $this->assertGreaterThanOrEqual(1, $adminNotifications->count());
        $adminNotif = $adminNotifications->firstWhere('data.event_type', 'new_booking');
        $this->assertNotNull($adminNotif);
        $this->assertEquals('New Booking Confirmed', $adminNotif->data['title']);
    }

    public function test_booking_cancellation_sends_notification_with_refund_details(): void
    {
        $customer = User::factory()->create();
        $admin = User::factory()->create(['role' => 'admin']);
        $location = ParkingLocation::factory()->create();
        $slot = ParkingSlot::factory()->create(['parking_location_id' => $location->id]);
        $vehicle = Vehicle::factory()->create(['user_id' => $customer->id]);

        // Booking starts in 3 hours -> 100% refund
        $booking = Booking::factory()->create([
            'user_id' => $customer->id,
            'parking_slot_id' => $slot->id,
            'vehicle_id' => $vehicle->id,
            'starts_at' => now()->addHours(3),
            'ends_at' => now()->addHours(5),
            'total_amount' => 120.00,
            'status' => 'confirmed',
            'payment_status' => 'paid',
        ]);

        $response = $this->actingAs($customer)->post(route('bookings.cancel', $booking));

        $response->assertRedirect(route('bookings.index'));
        $response->assertSessionHas('success');

        // Customer receives notification with refund amount
        $customerNotif = $customer->notifications()->first();
        $this->assertNotNull($customerNotif);
        $this->assertEquals('Booking Cancelled', $customerNotif->data['title']);
        $this->assertStringContainsString('120.00', $customerNotif->data['message']);

        // Admin receives cancellation notice
        $adminNotif = $admin->fresh()->notifications->firstWhere('data.event_type', 'booking_cancelled');
        $this->assertNotNull($adminNotif);
        $this->assertEquals('Booking Cancelled', $adminNotif->data['title']);
    }

    public function test_vehicle_check_in_and_check_out_send_admin_operational_notifications(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $location = ParkingLocation::factory()->create();
        $slot = ParkingSlot::factory()->create(['parking_location_id' => $location->id, 'code' => 'B05']);
        $vehicle = Vehicle::factory()->create(['registration' => 'WB01AB1234']);

        $booking = Booking::factory()->create([
            'parking_slot_id' => $slot->id,
            'vehicle_id' => $vehicle->id,
            'starts_at' => now()->subMinutes(10),
            'ends_at' => now()->addHour(),
            'status' => 'confirmed',
            'payment_status' => 'paid',
        ]);

        // Check in via staff update
        $response = $this->actingAs($admin)->patch(route('admin.bookings.update', $booking), [
            'action' => 'check_in',
        ]);
        $response->assertSessionHas('success');

        $this->assertEquals('checked_in', $booking->fresh()->status);
        $inNotif = $admin->fresh()->notifications->firstWhere('data.event_type', 'vehicle_entered');
        $this->assertNotNull($inNotif);
        $this->assertEquals('Vehicle Check-in', $inNotif->data['title']);
        $this->assertStringContainsString('WB01AB1234', $inNotif->data['message']);

        // Check out via staff update
        $response = $this->actingAs($admin)->patch(route('admin.bookings.update', $booking), [
            'action' => 'check_out',
        ]);
        $response->assertSessionHas('success');

        $this->assertEquals('completed', $booking->fresh()->status);
        $outNotif = $admin->fresh()->notifications->firstWhere('data.event_type', 'vehicle_exited');
        $this->assertNotNull($outNotif);
        $this->assertEquals('Vehicle Check-out', $outNotif->data['title']);
    }

    public function test_slot_status_update_sends_admin_operational_notification(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $location = ParkingLocation::factory()->create();
        $slot = ParkingSlot::factory()->create(['parking_location_id' => $location->id, 'code' => 'C03', 'status' => 'available']);

        $response = $this->actingAs($admin)->patch(route('admin.slots.update', $slot), [
            'status' => 'maintenance',
        ]);

        $response->assertSessionHas('success');
        $this->assertEquals('maintenance', $slot->fresh()->status);

        $notif = $admin->fresh()->notifications->firstWhere('data.event_type', 'slot_status_changed');
        $this->assertNotNull($notif);
        $this->assertEquals('Slot Status Updated', $notif->data['title']);
        $this->assertStringContainsString('C03', $notif->data['message']);
        $this->assertStringContainsString('maintenance', $notif->data['message']);
    }

    public function test_user_can_view_in_app_notifications_list(): void
    {
        $customer = User::factory()->create();
        $location = ParkingLocation::factory()->create();
        $slot = ParkingSlot::factory()->create(['parking_location_id' => $location->id]);
        $booking = Booking::factory()->create(['user_id' => $customer->id, 'parking_slot_id' => $slot->id]);

        $customer->notify(new BookingConfirmedNotification($booking));

        // Guest is redirected
        $this->get(route('notifications.index'))->assertRedirect(route('login'));

        // Customer sees notifications index
        $response = $this->actingAs($customer)->get(route('notifications.index'));
        $response->assertOk();
        $response->assertSee('Notifications');
        $response->assertSee('Booking Confirmed');
        $response->assertSee($slot->code);
    }

    public function test_user_can_mark_notification_as_read_and_read_all(): void
    {
        $customer = User::factory()->create();
        $location = ParkingLocation::factory()->create();
        $slot = ParkingSlot::factory()->create(['parking_location_id' => $location->id]);
        $booking = Booking::factory()->create(['user_id' => $customer->id, 'parking_slot_id' => $slot->id]);

        $customer->notify(new BookingConfirmedNotification($booking));
        $customer->notify(new BookingCancelledNotification($booking));

        $this->assertEquals(2, $customer->unreadNotifications()->count());

        $firstNotif = $customer->unreadNotifications()->first();

        // Mark single notification as read with redirect=back
        $response = $this->actingAs($customer)->post(route('notifications.read', $firstNotif->id).'?redirect=back');
        $response->assertSessionHas('success');
        $this->assertEquals(1, $customer->fresh()->unreadNotifications()->count());
        $this->assertNotNull($firstNotif->fresh()->read_at);

        // Mark all as read
        $response = $this->actingAs($customer)->post(route('notifications.readAll'));
        $response->assertSessionHas('success');
        $this->assertEquals(0, $customer->fresh()->unreadNotifications()->count());

        // Cannot mark another user's notification
        $otherUser = User::factory()->create();
        $this->actingAs($otherUser)->post(route('notifications.read', $firstNotif->id))->assertNotFound();
    }

    public function test_automated_reminder_command_dispatches_upcoming_and_expiring_notifications(): void
    {
        $customer = User::factory()->create();
        $location = ParkingLocation::factory()->create();
        $slot1 = ParkingSlot::factory()->create(['parking_location_id' => $location->id, 'code' => 'R01']);
        $slot2 = ParkingSlot::factory()->create(['parking_location_id' => $location->id, 'code' => 'R02']);

        // 1. Upcoming booking starting in 20 minutes
        $upcomingBooking = Booking::factory()->create([
            'user_id' => $customer->id,
            'parking_slot_id' => $slot1->id,
            'starts_at' => now()->addMinutes(20),
            'ends_at' => now()->addHours(2),
            'status' => 'confirmed',
        ]);

        // 2. Checked-in booking expiring in 10 minutes
        $expiringBooking = Booking::factory()->create([
            'user_id' => $customer->id,
            'parking_slot_id' => $slot2->id,
            'starts_at' => now()->subHour(),
            'ends_at' => now()->addMinutes(10),
            'status' => 'checked_in',
        ]);

        $this->artisan('parking:send-reminders')
            ->expectsOutputToContain('Sent 1 upcoming reminder(s) and 1 expiry alert(s)')
            ->assertSuccessful();

        $notifications = $customer->notifications()->get();
        $this->assertEquals(2, $notifications->count());

        $upcomingNotif = $notifications->firstWhere('data.type', 'upcoming_reservation');
        $this->assertNotNull($upcomingNotif);
        $this->assertEquals('Upcoming Parking', $upcomingNotif->data['title']);

        $expiringNotif = $notifications->firstWhere('data.type', 'session_expiring');
        $this->assertNotNull($expiringNotif);
        $this->assertEquals('Parking Session Expiring', $expiringNotif->data['title']);

        // Running again does not send duplicate notifications
        $this->artisan('parking:send-reminders')
            ->expectsOutputToContain('Sent 0 upcoming reminder(s) and 0 expiry alert(s)')
            ->assertSuccessful();

        $this->assertEquals(2, $customer->notifications()->count());
    }

    public function test_analytics_service_calculates_accurate_kpis_and_trends(): void
    {
        $location = ParkingLocation::factory()->create();
        $slots = ParkingSlot::factory()->count(10)->create([
            'parking_location_id' => $location->id,
            'status' => 'available',
        ]);

        $slots[0]->update(['status' => 'maintenance']);
        $slots[1]->update(['status' => 'blocked']);

        $customer = User::factory()->create();
        $vehicle = Vehicle::factory()->create(['user_id' => $customer->id, 'type' => 'car', 'is_ev' => true]);

        // 1. Checked-in booking today
        Booking::factory()->create([
            'user_id' => $customer->id,
            'vehicle_id' => $vehicle->id,
            'parking_slot_id' => $slots[2]->id,
            'starts_at' => now()->subHours(2),
            'ends_at' => now()->addHours(2),
            'status' => 'checked_in',
            'payment_status' => 'paid',
            'total_amount' => 150.00,
            'refund_amount' => 0.00,
        ]);

        // 2. Active hold today
        Booking::factory()->create([
            'user_id' => $customer->id,
            'vehicle_id' => $vehicle->id,
            'parking_slot_id' => $slots[3]->id,
            'starts_at' => now(),
            'ends_at' => now()->addHours(2),
            'status' => 'holding',
            'hold_expires_at' => now()->addMinutes(3),
        ]);

        // 3. Completed booking today
        Booking::factory()->create([
            'user_id' => $customer->id,
            'vehicle_id' => $vehicle->id,
            'parking_slot_id' => $slots[4]->id,
            'starts_at' => now()->subHours(4),
            'ends_at' => now()->subHour(),
            'status' => 'completed',
            'payment_status' => 'paid',
            'total_amount' => 100.00,
            'refund_amount' => 0.00,
        ]);

        // 4. Cancelled booking with partial refund
        Booking::factory()->create([
            'user_id' => $customer->id,
            'vehicle_id' => $vehicle->id,
            'parking_slot_id' => $slots[5]->id,
            'starts_at' => now()->subHour(),
            'ends_at' => now()->addHour(),
            'status' => 'cancelled',
            'payment_status' => 'partially_refunded',
            'total_amount' => 80.00,
            'refund_amount' => 40.00,
        ]);

        $analytics = (new AnalyticsService)->forLocation($location);

        $this->assertEquals(10, $analytics['total_slots']);
        $this->assertEquals(1, $analytics['active_vehicles']);
        $this->assertEquals(1, $analytics['active_holds']);
        $this->assertEquals(1, $analytics['maintenance_slots']);
        $this->assertEquals(1, $analytics['blocked_slots']);

        // Today revenue excludes cancelled bookings: checked_in (150) + completed (100) = 250.00
        $this->assertEquals(250.00, $analytics['today_revenue']);
        // Total revenue includes non-refunded portions of all paid bookings: 150 + 100 + 40 = 290.00
        $this->assertEquals(290.00, $analytics['total_revenue']);

        // Occupancy rate: 1 active vehicle / 10 slots = 10%
        $this->assertEquals(10.0, $analytics['occupancy_rate']);

        // Cancellation rate: 1 cancelled out of 4 total bookings = 25%
        $this->assertEquals(25.0, $analytics['cancellation_rate']);

        // Daily trend structure
        $this->assertCount(7, $analytics['daily_trend']);
        $todayTrend = end($analytics['daily_trend']);
        // 3 valid bookings today (excluding cancelled)
        $this->assertEquals(3, $todayTrend['count']);

        // Vehicle distribution
        $this->assertEquals(4, $analytics['vehicle_distribution']['car']);
        $this->assertEquals(4, $analytics['vehicle_distribution']['ev']);
    }

    public function test_admin_dashboard_renders_live_analytics_data(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $location = ParkingLocation::factory()->create(['name' => 'Metro Gateway Hub']);
        $slot = ParkingSlot::factory()->create(['parking_location_id' => $location->id]);

        Booking::factory()->create([
            'parking_slot_id' => $slot->id,
            'status' => 'checked_in',
            'starts_at' => now()->subHour(),
            'ends_at' => now()->addHour(),
            'total_amount' => 120.00,
            'payment_status' => 'paid',
        ]);

        $response = $this->actingAs($admin)->get(route('admin.dashboard', ['location' => $location->id]));

        $response->assertOk();
        $response->assertSee('FACILITY ANALYTICS');
        $response->assertSee('Metro Gateway Hub');
        $response->assertSee('OCCUPANCY RATE');
        $response->assertSee('TODAY\'S REVENUE', false);
        $response->assertSee('120.00');
    }
}
