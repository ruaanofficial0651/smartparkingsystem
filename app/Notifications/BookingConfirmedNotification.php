<?php

namespace App\Notifications;

use App\Models\Booking;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class BookingConfirmedNotification extends Notification
{
    use Queueable;

    public function __construct(public Booking $booking)
    {
        $this->booking->loadMissing(['slot.location', 'vehicle']);
    }

    /**
     * Get the notification's delivery channels.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    /**
     * Get the mail representation of the notification.
     */
    public function toMail(object $notifiable): MailMessage
    {
        $slotCode = $this->booking->slot?->code ?? 'N/A';
        $locationName = $this->booking->slot?->location?->name ?? 'Parking Facility';

        return (new MailMessage)
            ->subject("SmartPark Booking Confirmed: {$this->booking->reference}")
            ->greeting("Hello {$notifiable->name},")
            ->line("Your parking slot {$slotCode} has been successfully booked at {$locationName}.")
            ->line("Scheduled arrival: {$this->booking->starts_at->format('D, M j, g:i A')}")
            ->line("Vehicle: {$this->booking->vehicle?->registration}")
            ->action('View Digital Parking Pass', route('bookings.show', $this->booking))
            ->line('Present your digital QR pass at the entrance gate for quick verification.');
    }

    /**
     * Get the array representation of the notification.
     *
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $slotCode = $this->booking->slot?->code ?? 'N/A';
        $locationName = $this->booking->slot?->location?->name ?? 'Parking Facility';

        return [
            'booking_id' => $this->booking->id,
            'reference' => $this->booking->reference,
            'title' => 'Booking Confirmed',
            'message' => "Your parking slot {$slotCode} has been successfully booked at {$locationName}.",
            'url' => route('bookings.show', $this->booking),
            'type' => 'booking_confirmed',
        ];
    }
}
