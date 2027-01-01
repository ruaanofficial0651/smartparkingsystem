<?php

namespace App\Notifications;

use App\Models\Booking;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class BookingCancelledNotification extends Notification
{
    use Queueable;

    public function __construct(public Booking $booking)
    {
        $this->booking->loadMissing(['slot.location']);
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
        $mail = (new MailMessage)
            ->subject("SmartPark Booking Cancelled: {$this->booking->reference}")
            ->greeting("Hello {$notifiable->name},")
            ->line("Your parking reservation {$this->booking->reference} has been cancelled successfully.");

        if ($this->booking->refund_amount > 0) {
            $mail->line('A refund of ₹'.number_format((float) $this->booking->refund_amount, 2).' has been processed.');
        }

        return $mail->action('Find Another Space', route('parking.index'));
    }

    /**
     * Get the array representation of the notification.
     *
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $refundText = $this->booking->refund_amount > 0
            ? ' Refund of ₹'.number_format((float) $this->booking->refund_amount, 2).' processed.'
            : '';

        return [
            'booking_id' => $this->booking->id,
            'reference' => $this->booking->reference,
            'title' => 'Booking Cancelled',
            'message' => "Your booking {$this->booking->reference} has been cancelled successfully.{$refundText}",
            'url' => route('bookings.index'),
            'type' => 'booking_cancelled',
        ];
    }
}
