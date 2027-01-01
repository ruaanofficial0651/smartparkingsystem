<?php

use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('App.Models.User.{id}', function (User $user, int $id): bool {
    return (int) $user->id === (int) $id;
});

// Public channels for live parking availability
Broadcast::channel('parking.{locationId}', function (): bool {
    return true;
});

Broadcast::channel('parking.all', function (): bool {
    return true;
});
