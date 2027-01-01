<?php

namespace Database\Seeders;

use App\Models\Booking;
use App\Models\ParkingLocation;
use App\Models\ParkingSlot;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $admin = User::updateOrCreate(['email' => 'ruaan@example.com'], [
            'name' => 'Ruaan',
            'password' => 'Ruaan@2026!',
            'role' => 'admin',
            'email_verified_at' => now(),
        ]);
        $customer = User::updateOrCreate(['email' => 'driver@smartpark.test'], [
            'name' => 'Aarav Mehta',
            'password' => 'Parking@2026!',
            'role' => 'customer',
            'email_verified_at' => now(),
        ]);

        $vehicle = Vehicle::query()->where('model', 'Honda City')->where('registration', 'like', '%RU4242')->first() ?? new Vehicle;
        $vehicle->fill([
            'user_id' => $customer->id,
            'registration' => 'WB01RU4242',
            'type' => 'car',
            'model' => 'Honda City',
            'color' => 'Silver',
            'is_ev' => false,
        ])->save();
        Vehicle::query()->where('model', 'Electric sedan')->where('registration', 'like', '%EV2026')->firstOrNew()->fill([
            'user_id' => $admin->id,
            'registration' => 'WB01EV2026',
            'type' => 'car',
            'model' => 'Electric sedan',
            'color' => 'Pearl white',
            'is_ev' => true,
        ])->save();
        if ($userAkash = User::where('email', 'akasht@gmail.com')->first()) {
            Vehicle::query()->where('user_id', $userAkash->id)->where('model', 'YAMAHA R1')->firstOrNew()->fill([
                'user_id' => $userAkash->id,
                'registration' => 'WB09AK5678',
                'type' => 'two_wheeler',
                'model' => 'YAMAHA R1',
                'color' => 'Black',
                'is_ev' => false,
            ])->save();
        }

        $places = [
            ['name' => 'Quest Mall Parking', 'slug' => 'quest-mall-kolkata', 'city' => 'Kolkata', 'address' => '33, Syed Amir Ali Ave, Park Circus, Beck Bagan Row, Kolkata, West Bengal 700017', 'latitude' => 22.53905, 'longitude' => 88.36573, 'description' => 'Parking beside Quest Mall in Park Circus.', 'hourly_rate' => 40, 'rating' => 4.8],
            ['name' => 'City Centre Siliguri Parking', 'slug' => 'city-centre-siliguri', 'city' => 'Siliguri', 'address' => 'NH 31, Matigara, Uttorayon, Siliguri, West Bengal 734010', 'latitude' => 26.723785, 'longitude' => 88.3942301, 'description' => 'Parking at City Centre Siliguri in Uttorayon.', 'hourly_rate' => 30, 'rating' => 4.6],
            ['name' => 'Junction Mall Parking', 'slug' => 'junction-mall-durgapur', 'city' => 'Durgapur', 'address' => 'City Centre, Mauja - Faridpur, Near Citi Residency, Durgapur, West Bengal 713216', 'latitude' => 23.53909, 'longitude' => 87.29117, 'description' => 'Parking at Junction Mall in Durgapur City Centre.', 'hourly_rate' => 60, 'rating' => 4.7],
        ];
        $locations = [];

        foreach ($places as $place) {
            $location = ParkingLocation::query()
                ->where('slug', $place['slug'])
                ->orWhere('name', $place['name'])
                ->first() ?? new ParkingLocation;
            $location->fill([
                ...$place,
                'opens_at' => '06:00:00',
                'closes_at' => '23:00:00',
                'is_active' => true,
            ])->save();
            $locations[] = $location;

            foreach (range(1, 24) as $number) {
                $code = 'A'.str_pad((string) $number, 2, '0', STR_PAD_LEFT);
                ParkingSlot::updateOrCreate(
                    ['parking_location_id' => $location->id, 'code' => $code],
                    [
                        'floor' => $number > 16 ? 'Level 1' : 'Ground',
                        'zone' => in_array($number, [21, 22], true) ? 'EV charging' : ($number > 16 ? 'North' : 'General'),
                        'vehicle_type' => 'any',
                        'is_ev' => $number === 21 || $number === 22,
                        'status' => $number === 24 ? 'maintenance' : 'available',
                    ],
                );
            }
        }

        $occupiedSlot = ParkingSlot::where('parking_location_id', $locations[0]->id)->where('code', 'A02')->firstOrFail();
        $reservedSlot = ParkingSlot::where('parking_location_id', $locations[0]->id)->where('code', 'A03')->firstOrFail();

        Booking::updateOrCreate(['reference' => 'PKG-DEMO-LIVE-001'], [
            'user_id' => $customer->id,
            'vehicle_id' => $vehicle->id,
            'parking_slot_id' => $occupiedSlot->id,
            'starts_at' => now()->subMinutes(20),
            'ends_at' => now()->addMinutes(45),
            'hourly_rate' => 40,
            'total_amount' => 80,
            'status' => 'checked_in',
            'payment_status' => 'unpaid',
            'entry_at' => now()->subMinutes(20),
        ]);
        Booking::updateOrCreate(['reference' => 'PKG-DEMO-NEXT-002'], [
            'user_id' => $customer->id,
            'vehicle_id' => $vehicle->id,
            'parking_slot_id' => $reservedSlot->id,
            'starts_at' => now()->addMinutes(90),
            'ends_at' => now()->addMinutes(210),
            'hourly_rate' => 40,
            'total_amount' => 80,
            'status' => 'confirmed',
            'payment_status' => 'unpaid',
        ]);
    }
}
