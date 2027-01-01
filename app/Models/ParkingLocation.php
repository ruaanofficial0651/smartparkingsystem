<?php

namespace App\Models;

use Database\Factories\ParkingLocationFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ParkingLocation extends Model
{
    /** @use HasFactory<ParkingLocationFactory> */
    use HasFactory;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'hourly_rate' => 'decimal:2',
            'rating' => 'decimal:1',
        ];
    }

    public function slots(): HasMany
    {
        return $this->hasMany(ParkingSlot::class);
    }
}
