<?php

namespace Database\Factories;

use App\Models\ParkingLocation;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<ParkingLocation>
 */
class ParkingLocationFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $place = fake()->randomElement([
            [
                'name' => 'Quest Mall Parking',
                'city' => 'Kolkata',
                'address' => '33, Syed Amir Ali Ave, Park Circus, Beck Bagan Row, Kolkata, West Bengal 700017',
                'latitude' => 22.53905,
                'longitude' => 88.36573,
            ],
            [
                'name' => 'City Centre Siliguri Parking',
                'city' => 'Siliguri',
                'address' => 'NH 31, Matigara, Uttorayon, Siliguri, West Bengal 734010',
                'latitude' => 26.723785,
                'longitude' => 88.3942301,
            ],
            [
                'name' => 'Junction Mall Parking',
                'city' => 'Durgapur',
                'address' => 'City Centre, Mauja - Faridpur, Near Citi Residency, Durgapur, West Bengal 713216',
                'latitude' => 23.53909,
                'longitude' => 87.29117,
            ],
        ]);

        return [
            ...$place,
            'slug' => Str::slug($place['name'].'-'.fake()->unique()->randomNumber(4)),
            'description' => fake()->sentence(),
            'opens_at' => '06:00:00',
            'closes_at' => '23:00:00',
            'hourly_rate' => 40.00,
            'rating' => 4.5,
            'is_active' => true,
        ];
    }
}
