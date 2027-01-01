<?php

namespace Database\Factories;

use App\Models\ParkingLocation;
use App\Models\ParkingSlot;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ParkingSlot>
 */
class ParkingSlotFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'parking_location_id' => ParkingLocation::factory(),
            'code' => 'A'.str_pad((string) fake()->unique()->numberBetween(1, 999), 3, '0', STR_PAD_LEFT),
            'floor' => 'Ground',
            'zone' => 'General',
            'vehicle_type' => 'any',
            'slot_type' => 'regular',
            'is_ev' => false,
            'charging_rate' => null,
            'charging_cost_per_hour' => null,
            'status' => 'available',
        ];
    }
}
