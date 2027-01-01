<?php

namespace App\Notifications;

use App\Models\Booking;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class SessionExpiringNotification extends Notification
{
    use Queueable;

    public function __construct(public Booking $booking)
    {
        $this->booking->loadMissing(['slot.location']);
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
            ->subject("Parking Expiry Warning: {$this->booking->reference}")
            ->greeting("Hello {$notifiable->name},")
            ->line("Your parking session at {$locationName} (Slot: {$slotCode}) will expire in 15 minutes at {$this->booking->ends_at->format('g:i A')}.")
            ->line('Please return to your vehicle to avoid overstay surcharges.')
            ->action('View Pass Details', route('bookings.show', $this->booking));
    }

    public function toArray(object $notifiable): array
    {
        $slotCode = $this->booking->slot?->code ?? 'N/A';
        $locationName = $this->booking->slot?->location?->name ?? 'Parking Facility';

        return [
            'booking_id' => $this->booking->id,
            'reference' => $this->booking->reference,
            'title' => 'Parking Session Expiring',
            'message' => "Your parking session will expire in 15 minutes at {$locationName} (Slot: {$slotCode}).",
            'url' => route('bookings.show', $this->booking),
            'type' => 'session_expiring',
        ];
    }
}
