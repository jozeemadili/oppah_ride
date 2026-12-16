<?php

namespace Tests\Feature;

use App\Models\FareRule;
use App\Models\SurgeRule;
use App\Models\User;
use App\Models\VehicleCategory;
use App\Models\Zone;
use App\Services\FareService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class FareEstimateTest extends TestCase
{
    use RefreshDatabase;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        config(['ride.maps.driver' => 'osm']);

        $rider = User::create(['name' => 'Asha', 'phone' => '255712345678']);
        $rider->riderProfile()->create();
        $this->token = $rider->createToken('t', ['rider'])->plainTextToken;

        // OSRM: 8.5 km, 20 minutes
        Http::fake([
            'router.project-osrm.org/*' => Http::response(['code' => 'Ok', 'routes' => [[
                'distance' => 8500, 'duration' => 1200,
                'geometry' => ['coordinates' => [[39.2803, -6.8163], [39.25, -6.79], [39.2207, -6.7728]]],
            ]]]),
            'nominatim.openstreetmap.org/search*' => Http::response([[
                'name' => 'Mlimani City', 'lat' => '-6.7728', 'lon' => '39.2207',
                'address' => ['road' => 'Sam Nujoma Road', 'suburb' => 'Ubungo', 'city' => 'Dar es Salaam'],
            ]]),
            'nominatim.openstreetmap.org/reverse*' => Http::response([
                'name' => '', 'lat' => '-6.8163', 'lon' => '39.2803',
                'address' => ['road' => 'Bibi Titi Mohamed Road', 'suburb' => 'Mnazi Mmoja', 'city' => 'Dar es Salaam'],
            ]),
        ]);
    }

    private function estimate(array $pickup = [-6.8163, 39.2803], array $dropoff = [-6.7728, 39.2207])
    {
        return $this->withToken($this->token)->postJson('/api/v1/rider/fare-estimate', [
            'pickup' => ['lat' => $pickup[0], 'lng' => $pickup[1]],
            'dropoff' => ['lat' => $dropoff[0], 'lng' => $dropoff[1]],
        ]);
    }

    public function test_prices_for_every_vehicle_type(): void
    {
        $res = $this->estimate()->assertOk()->assertJson([
            'zone' => ['name' => 'Dar es Salaam'],
            'route' => ['distance_m' => 8500, 'duration_s' => 1200],
            'currency' => 'TZS',
        ]);
        $this->assertCount(3, $res->json('route.polyline'));
        $this->assertSame([-6.8163, 39.2803], $res->json('route.polyline.0'));

        // Boda: 500 + 400 x 8.5 + 50 x 20 = 4,900
        $options = collect($res->json('options'))->keyBy('code');
        $this->assertSame(['boda', 'bajaji', 'lite', 'comfort', 'xl'], $options->keys()->all());
        $this->assertSame(4900, $options['boda']['fare']);
        // Lite: 1500 + 900 x 8.5 + 100 x 20 = 11,150 -> rounded up to 11,200
        $this->assertSame(11200, $options['lite']['fare']);
    }

    public function test_minimum_fare_and_surge(): void
    {
        $rule = FareRule::whereHas('category', fn ($q) => $q->where('code', 'boda'))->first();
        $fares = app(FareService::class);
        $this->assertSame(1500, $fares->price($rule, 500, 60)); // short trip: minimum

        SurgeRule::create([
            'zone_id' => $rule->zone_id, 'vehicle_category_id' => $rule->vehicle_category_id,
            'multiplier' => 1.5, 'starts_at' => now()->subMinute(), 'ends_at' => now()->addHour(),
        ]);
        $options = collect($this->estimate()->assertOk()->json('options'))->keyBy('code');
        $this->assertSame(7400, $options['boda']['fare']); // 4,900 x 1.5 = 7,350 -> 7,400
        $this->assertEquals(1.5, $options['boda']['surge']);
        $this->assertSame(11200, $options['lite']['fare']); // other types unchanged
    }

    public function test_outside_service_area(): void
    {
        $this->estimate([-3.3869, 36.6830], [-3.37, 36.69])->assertStatus(422)->assertJsonValidationErrors('pickup');
        $this->estimate([-6.8163, 39.2803], [-3.37, 36.69])->assertStatus(422)->assertJsonValidationErrors('dropoff');
    }

    public function test_inactive_types_are_hidden(): void
    {
        VehicleCategory::where('code', 'xl')->update(['active' => false]);
        $codes = collect($this->estimate()->assertOk()->json('options'))->pluck('code');
        $this->assertNotContains('xl', $codes);
    }

    public function test_route_failure_is_a_friendly_error(): void
    {
        Http::swap(new \Illuminate\Http\Client\Factory()); // drop the working route from setUp
        Http::fake(['router.project-osrm.org/*' => Http::response(['code' => 'NoRoute'], 400)]);
        $this->estimate()->assertStatus(503)->assertJsonStructure(['message']);
    }

    public function test_search_reverse_and_saved_places(): void
    {
        $api = $this->withToken($this->token);
        $api->getJson('/api/v1/places/search?q=mlimani&lat=-6.8&lng=39.28')->assertOk()
            ->assertJson(['data' => [['name' => 'Mlimani City', 'address' => 'Sam Nujoma Road, Ubungo, Dar es Salaam']]]);
        $api->getJson('/api/v1/places/reverse?lat=-6.8163&lng=39.2803')->assertOk()
            ->assertJson(['data' => ['name' => 'Bibi Titi Mohamed Road', 'address' => 'Mnazi Mmoja, Dar es Salaam']]);

        $api->postJson('/api/v1/rider/places', ['label' => 'Nyumbani', 'address' => 'Sinza', 'lat' => -6.77, 'lng' => 39.22])->assertOk();
        $api->postJson('/api/v1/rider/places', ['label' => 'Nyumbani', 'address' => 'Mbezi', 'lat' => -6.73, 'lng' => 39.1])->assertOk();
        $places = $api->getJson('/api/v1/rider/places')->assertOk()->json('data');
        $this->assertCount(1, $places); // same label replaced
        $this->assertSame('Mbezi', $places[0]['address']);

        $api->deleteJson('/api/v1/rider/places/'.$places[0]['id'])->assertOk();
        $this->assertCount(0, $api->getJson('/api/v1/rider/places')->json('data'));
    }

    public function test_driver_token_cannot_estimate(): void
    {
        $driver = User::create(['name' => 'D', 'phone' => '255754000111', 'role' => 'driver']);
        $this->withToken($driver->createToken('t', ['driver'])->plainTextToken)
            ->postJson('/api/v1/rider/fare-estimate', [])->assertForbidden();
    }
}
