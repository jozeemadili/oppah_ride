<?php

namespace Tests\Feature;

use App\Models\FareRule;
use App\Models\SurgeRule;
use App\Models\User;
use App\Models\VehicleCategory;
use App\Models\Zone;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminPricingTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->admin = User::create(['name' => 'Ops', 'email' => 'ops@test.tz', 'role' => 'operations', 'password' => 'secret123']);
    }

    public function test_pages_open(): void
    {
        $zone = Zone::first();
        $this->actingAs($this->admin)->get(route('admin.pricing.categories'))->assertOk()->assertSee('Bajaji');
        $this->actingAs($this->admin)->get(route('admin.pricing.zones'))->assertOk()->assertSee('Dar es Salaam');
        $this->actingAs($this->admin)->get(route('admin.pricing.zone', $zone))->assertOk()->assertSee('Per km');
    }

    public function test_update_fares_and_vehicle_type(): void
    {
        $zone = Zone::first();
        $boda = VehicleCategory::where('code', 'boda')->first();
        $fares = FareRule::where('zone_id', $zone->id)->get()->mapWithKeys(fn ($r) => [$r->vehicle_category_id => [
            'base_fare' => $r->base_fare, 'per_km' => $r->per_km, 'per_minute' => $r->per_minute, 'minimum_fare' => $r->minimum_fare,
            'cancellation_fee' => $r->cancellation_fee, 'commission_pct' => 15, 'active' => 1,
        ]])->all();
        $fares[$boda->id]['per_km'] = 450;
        unset($fares[$boda->id]['active']); // switched off

        $this->actingAs($this->admin)->post(route('admin.pricing.fares.update', $zone), ['fares' => $fares])->assertRedirect();
        $rule = FareRule::where('zone_id', $zone->id)->where('vehicle_category_id', $boda->id)->first();
        $this->assertSame(450, $rule->per_km);
        $this->assertFalse($rule->active);

        $this->actingAs($this->admin)->post(route('admin.pricing.categories.update', $boda), [
            'name' => 'Boda Boda', 'description' => 'Pikipiki', 'seats' => 1, 'sort' => 1, 'active' => 1,
        ])->assertRedirect();
        $this->assertSame('Boda Boda', $boda->fresh()->name);
    }

    public function test_surge_start_and_end(): void
    {
        $zone = Zone::first();
        $this->actingAs($this->admin)->post(route('admin.pricing.surge.store', $zone), ['multiplier' => 1.4, 'minutes' => 30])->assertRedirect();
        $surge = SurgeRule::first();
        $this->assertTrue($surge->ends_at->isFuture());

        $this->actingAs($this->admin)->post(route('admin.pricing.surge.end', $surge))->assertRedirect();
        $this->assertFalse($surge->fresh()->ends_at->isFuture());
    }

    public function test_new_city_starts_off(): void
    {
        $this->actingAs($this->admin)->post(route('admin.pricing.zones.store'), [
            'name' => 'Arusha', 'center_lat' => -3.3869, 'center_lng' => 36.6830, 'radius_km' => 20,
        ])->assertRedirect();
        $this->assertFalse(Zone::where('name', 'Arusha')->first()->active);
    }

    public function test_support_role_cannot_change_prices(): void
    {
        $support = User::create(['name' => 'S', 'email' => 's@test.tz', 'role' => 'support', 'password' => 'secret123']);
        $this->actingAs($support)->get(route('admin.pricing.zones'))->assertForbidden();
    }
}
