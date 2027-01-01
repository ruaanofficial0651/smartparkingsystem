<?php

namespace App\Notifications;

use App\Models\Booking;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class UpcomingReservationNotification extends Notification
{
    use Queueable;

    public function __construct(public Booking $booking)
    {
        $this->booking->loadMissing(['slot.location', 'vehicle']);
    }

    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $slotCode = $this->booking->slot?->code ?? 'N/A';
        $locationName = $this->booking->slot?->location?->name ?? 'Parking Facility';

        return (new MailMessage)
            ->subject("Upcoming Parking Reminder: {$this->booking->reference}")
            ->greeting("Hello {$notifiable->name},")
            ->line("Your parking reservation starts in 30 minutes at {$locationName}.")
            ->line("Designated slot: {$slotCode}")
            ->line("Vehicle: {$this->booking->vehicle?->registration}")
            ->action('View Digital Pass', route('bookings.show', $this->booking))
            ->line('Please have your QR pass ready when arriving at the gate.');
    }

    public function toArray(object $notifiable): array
    {
        $slotCode = $this->booking->slot?->code ?? 'N/A';
        $locationName = $this->booking->slot?->location?->name ?? 'Parking Facility';

        return [
            'booking_id' => $this->booking->id,
            'reference' => $this->booking->reference,
            'title' => 'Upcoming Parking',
            'message' => "Your parking reservation starts in 30 minutes at {$locationName} (Slot: {$slotCode}).",
            'url' => route('bookings.show', $this->booking),
            'type' => 'upcoming_reservation',
        ];
    }
}
