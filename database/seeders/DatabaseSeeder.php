<?php

namespace Database\Seeders;

use App\Models\FareRule;
use App\Models\User;
use App\Models\VehicleCategory;
use App\Models\Zone;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // First admin: email and password come from .env (ADMIN_EMAIL, ADMIN_PASSWORD).
        $email = env('ADMIN_EMAIL');
        $password = env('ADMIN_PASSWORD');
        if ($email && $password) {
            User::updateOrCreate(['email' => $email], [
                'name' => 'Oppah Admin',
                'role' => User::SUPER_ADMIN,
                'status' => 'active',
                'password' => $password,
            ]);
        } else {
            $this->command?->warn('ADMIN_EMAIL / ADMIN_PASSWORD not set in .env: no admin user created.');
        }

        $categories = [
            ['boda', 'Boda', 'Pikipiki, abiria 1', 1, 1],
            ['bajaji', 'Bajaji', 'Bajaji, hadi abiria 3', 3, 2],
            ['lite', 'Lite', 'Gari dogo, bei nafuu', 4, 3],
            ['comfort', 'Comfort', 'Gari jipya na pana zaidi', 4, 4],
            ['xl', 'XL', 'Gari kubwa, hadi abiria 6', 6, 5],
        ];
        foreach ($categories as [$code, $name, $description, $seats, $sort]) {
            VehicleCategory::updateOrCreate(['code' => $code], compact('name', 'description', 'seats', 'sort'));
        }

        $dar = Zone::updateOrCreate(['name' => 'Dar es Salaam'], ['center_lat' => -6.7924, 'center_lng' => 39.2083, 'radius_km' => 40]);

        // Starting fares in TZS, to be tuned from the admin portal.
        $fares = [
            'boda' => [500, 400, 50, 1500, 500],
            'bajaji' => [800, 600, 70, 2500, 700],
            'lite' => [1500, 900, 100, 4000, 1000],
            'comfort' => [2000, 1200, 130, 5000, 1500],
            'xl' => [2500, 1500, 150, 6500, 2000],
        ];
        foreach ($fares as $code => [$base, $perKm, $perMinute, $minimum, $cancel]) {
            FareRule::updateOrCreate(
                ['zone_id' => $dar->id, 'vehicle_category_id' => VehicleCategory::where('code', $code)->value('id')],
                ['base_fare' => $base, 'per_km' => $perKm, 'per_minute' => $perMinute, 'minimum_fare' => $minimum,
                 'cancellation_fee' => $cancel, 'commission_pct' => 15],
            );
        }
    }
}
