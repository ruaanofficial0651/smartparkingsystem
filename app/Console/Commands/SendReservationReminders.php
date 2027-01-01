<?php

namespace App\Console\Commands;

use App\Models\Booking;
use App\Notifications\SessionExpiringNotification;
use App\Notifications\UpcomingReservationNotification;
use Illuminate\Console\Command;

class SendReservationReminders extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'parking:send-reminders';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Send automated upcoming reservation and session expiration notifications';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $now = now();
        $sentUpcoming = 0;
        $sentExpiring = 0;

        // 1. Upcoming reservations (starts within 30 minutes)
        $upcomingBookings = Booking::query()
            ->where('status', 'confirmed')
            ->where('starts_at', '>=', $now)
            ->where('starts_at', '<=', $now->copy()->addMinutes(30))
            ->with(['user', 'slot.location', 'vehicle'])
            ->get();

        foreach ($upcomingBookings as $booking) {
            $user = $booking->user;
            if (! $user) {
                continue;
            }

            $alreadyNotified = $user->notifications()
                ->where('type', UpcomingReservationNotification::class)
                ->where('data->booking_id', $booking->id)
                ->exists();

            if (! $alreadyNotified) {
                $user->notify(new UpcomingReservationNotification($booking));
                $sentUpcoming++;
            }
        }

        // 2. Sessions expiring soon (ends within 15 minutes)
        $expiringBookings = Booking::query()
            ->where('status', 'checked_in')
            ->where('ends_at', '>=', $now)
            ->where('ends_at', '<=', $now->copy()->addMinutes(15))
            ->with(['user', 'slot.location'])
            ->get();

        foreach ($expiringBookings as $booking) {
            $user = $booking->user;
            if (! $user) {
                continue;
            }

            $alreadyNotified = $user->notifications()
                ->where('type', SessionExpiringNotification::class)
                ->where('data->booking_id', $booking->id)
                ->exists();

            if (! $alreadyNotified) {
                $user->notify(new SessionExpiringNotification($booking));
                $sentExpiring++;
            }
        }

        $this->info("Reminder run complete. Sent {$sentUpcoming} upcoming reminder(s) and {$sentExpiring} expiry alert(s).");

        return Command::SUCCESS;
    }
}
