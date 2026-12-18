<?php

namespace Database\Seeders;

use App\Models\Zone;
use Illuminate\Database\Seeder;

/**
 * Adds Njombe as a city, with fares copied from Dar es Salaam as a start.
 * Safe to run again: an existing Njombe and its fares are left as they are.
 *   php artisan db:seed --class=NjombeSeeder --force
 */
class NjombeSeeder extends Seeder
{
    public function run(): void
    {
        $njombe = Zone::firstOrCreate(['name' => 'Njombe'], [
            'center_lat' => -9.3333, 'center_lng' => 34.7667, 'radius_km' => 15, 'active' => true,
        ]);
        $dar = Zone::where('name', 'Dar es Salaam')->first();
        if (! $dar) {
            return;
        }
        foreach ($dar->fareRules as $rule) {
            $njombe->fareRules()->firstOrCreate(
                ['vehicle_category_id' => $rule->vehicle_category_id],
                collect($rule->getAttributes())->except(['id', 'zone_id', 'vehicle_category_id', 'created_at', 'updated_at'])->all(),
            );
        }
        $this->command?->info("Njombe: {$njombe->fareRules()->count()} fares, ".($njombe->active ? 'on' : 'off'));
    }
}
