<?php

namespace Database\Factories;

use App\Models\Booking;
use App\Models\ParkingSlot;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Booking>
 */
class BookingFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $startsAt = now()->addHour();
        $endsAt = $startsAt->copy()->addHours(2);

        return [
            'reference' => 'PKG-'.now()->format('Ymd').'-'.Str::upper(Str::random(6)),
            'user_id' => User::factory(),
            'vehicle_id' => Vehicle::factory(),
            'parking_slot_id' => ParkingSlot::factory(),
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
            'hourly_rate' => 40.00,
            'total_amount' => 80.00,
            'status' => 'confirmed',
            'payment_status' => 'unpaid',
            'hold_expires_at' => null,
            'cancelled_at' => null,
            'entry_at' => null,
            'exit_at' => null,
        ];
    }
}
