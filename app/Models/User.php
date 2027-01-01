<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password', 'role', 'assigned_location_id'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function vehicles(): HasMany
    {
        return $this->hasMany(Vehicle::class);
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    public function assignedLocation(): BelongsTo
    {
        return $this->belongsTo(ParkingLocation::class, 'assigned_location_id');
    }

    public function isSuperAdmin(): bool
    {
        return $this->role === 'admin';
    }

    public function isParkingStaff(): bool
    {
        return in_array($this->role, ['admin', 'operator', 'staff'], true);
    }

    public function canManageLocation(int|ParkingLocation $location): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }

        $locationId = $location instanceof ParkingLocation ? $location->id : (int) $location;

        return $this->assigned_location_id !== null && $this->assigned_location_id === $locationId;
    }
}
