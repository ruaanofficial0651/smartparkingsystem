<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class AdminOperationalNotification extends Notification
{
    use Queueable;

    public function __construct(
        public string $title,
        public string $message,
        public string $eventType, // new_booking, payment_received, parking_full, vehicle_entered, vehicle_exited, slot_status_changed
        public ?string $url = null,
        public ?array $meta = []
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'title' => $this->title,
            'message' => $this->message,
            'event_type' => $this->eventType,
            'url' => $this->url ?? route('admin.dashboard'),
            'meta' => $this->meta,
            'created_at' => now()->toIso8601String(),
        ];
    }
}
