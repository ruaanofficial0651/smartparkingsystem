<?php

namespace App\Models;

use Database\Factories\ParkingSlotFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ParkingSlot extends Model
{
    /** @use HasFactory<ParkingSlotFactory> */
    use HasFactory;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'is_ev' => 'boolean',
            'charging_cost_per_hour' => 'decimal:2',
        ];
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(ParkingLocation::class, 'parking_location_id');
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    public function isAvailable(): bool
    {
        return $this->status === 'available';
    }

    public function isMaintenance(): bool
    {
        return $this->status === 'maintenance';
    }

    public function isBlocked(): bool
    {
        return $this->status === 'blocked';
    }
}
