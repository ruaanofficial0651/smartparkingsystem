<?php

namespace Database\Factories;

use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Vehicle>
 */
class VehicleFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'registration' => strtoupper(fake()->unique()->bothify('WB##??####')),
            'type' => fake()->randomElement(['car', 'suv', 'two_wheeler', 'van']),
            'model' => fake()->randomElement(['Honda City', 'Hyundai Creta', 'Tata Nexon', 'Maruti Swift']),
            'color' => fake()->safeColorName(),
            'is_ev' => fake()->boolean(20),
        ];
    }
}
