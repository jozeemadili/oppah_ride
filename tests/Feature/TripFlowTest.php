<?php

namespace Tests\Feature;

use App\Events\DriverMoved;
use App\Events\OfferClosed;
use App\Events\TripChanged;
use App\Events\TripOffered;
use App\Models\DriverProfile;
use App\Models\Trip;
use App\Models\TripOffer;
use App\Models\User;
use App\Models\VehicleCategory;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class TripFlowTest extends TestCase
{
    use RefreshDatabase;

    private User $rider;

    private string $riderToken;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        config(['ride.maps.driver' => 'osm']);
        Queue::fake();
        Event::fake([TripChanged::class, TripOffered::class, OfferClosed::class, DriverMoved::class]);
        Http::fake(['router.project-osrm.org/*' => Http::response(['code' => 'Ok', 'routes' => [[
            'distance' => 8500, 'duration' => 1200,
            'geometry' => ['coordinates' => [[39.2803, -6.8163], [39.2207, -6.7728]]],
        ]]])]);

        $this->rider = User::create(['name' => 'Asha', 'phone' => '255712345678']);
        $this->rider->riderProfile()->create();
        $this->riderToken = $this->rider->createToken('t', ['rider'])->plainTextToken;
    }

    /** An approved, online driver of a type, $km from Posta. */
    private function driver(string $code = 'boda', float $km = 1, string $phone = '255754000001'): array
    {
        $user = User::create(['name' => "Driver {$phone}", 'phone' => $phone, 'role' => 'driver']);
        $profile = $user->driverProfile()->create([
            'status' => 'approved', 'is_online' => true,
            'last_lat' => -6.8163 + $km / 111, 'last_lng' => 39.2803, 'last_seen_at' => now(),
        ]);
        $profile->vehicles()->create([
            'vehicle_category_id' => VehicleCategory::where('code', $code)->value('id'),
            'plate_no' => 'MC'.substr($phone, -4), 'make' => 'TVS', 'colour' => 'Red', 'status' => 'approved', 'is_current' => true,
        ]);

        return [$user, $user->createToken('t', ['driver'])->plainTextToken];
    }

    private function request(string $code = 'boda')
    {
        return $this->withToken($this->riderToken)->postJson('/api/v1/rider/trips', [
            'pickup' => ['lat' => -6.8163, 'lng' => 39.2803, 'address' => 'Posta'],
            'dropoff' => ['lat' => -6.7728, 'lng' => 39.2207, 'address' => 'Mlimani City'],
            'vehicle_category_id' => VehicleCategory::where('code', $code)->value('id'),
        ]);
    }

    public function test_full_trip(): void
    {
        [$near, $nearToken] = $this->driver('boda', 1, '255754000001');
        $this->driver('boda', 4, '255754000002');   // further away
        $this->driver('lite', 0.5, '255754000003'); // closer, wrong type

        $trip = $this->request()->assertOk()->assertJson(['data' => ['status' => 'searching', 'fare' => 4900]])->json('data');

        // offered to the nearest boda first
        $offer = TripOffer::firstOrFail();
        $this->assertSame($near->id, $offer->driver_id);
        Event::assertDispatched(TripOffered::class);

        $state = $this->withToken($nearToken)->getJson('/api/v1/driver/state')->assertOk()->json();
        $this->assertSame($offer->id, $state['offer']['offer_id']);
        $this->assertSame(4900, $state['offer']['fare']);

        $this->withToken($nearToken)->postJson("/api/v1/driver/offers/{$offer->id}/accept")->assertOk()
            ->assertJson(['data' => ['status' => 'driver_assigned', 'rider' => ['name' => 'Asha', 'phone' => '255712345678']]]);

        $rider = $this->withToken($this->riderToken)->getJson('/api/v1/rider/trips/current')->assertOk()->json('data');
        $this->assertSame('driver_assigned', $rider['status']);
        $this->assertSame('MC0001', $rider['vehicle']['plate_no']);
        $this->assertSame('255754000001', $rider['driver']['phone']);

        // the driver moves: the rider's map follows
        $this->withToken($nearToken)->postJson('/api/v1/driver/location', ['lat' => -6.815, 'lng' => 39.28, 'heading' => 90])->assertOk();
        Event::assertDispatched(DriverMoved::class, fn ($e) => $e->tripId === $trip['id']);

        // steps cannot be skipped
        $this->withToken($nearToken)->postJson("/api/v1/driver/trips/{$trip['id']}/complete")->assertStatus(422);
        foreach (['arrived' => 'driver_arrived', 'start' => 'in_progress', 'complete' => 'completed'] as $step => $status) {
            $this->withToken($nearToken)->postJson("/api/v1/driver/trips/{$trip['id']}/{$step}")->assertOk()->assertJson(['data' => ['status' => $status]]);
        }

        $done = Trip::find($trip['id']);
        $this->assertSame(4900, $done->final_fare);
        $this->assertSame(735, $done->commission); // 15%
        $this->assertSame('paid_cash', $done->payment_status);
        $profile = $near->driverProfile->fresh();
        $this->assertSame(-735, $profile->balance); // cash: commission owed
        $this->assertSame(1, $profile->trips_count);

        // ratings both ways
        $this->withToken($this->riderToken)->postJson("/api/v1/rider/trips/{$trip['id']}/rate", ['stars' => 4])->assertOk();
        $this->withToken($nearToken)->postJson("/api/v1/driver/trips/{$trip['id']}/rate", ['stars' => 5])->assertOk();
        $this->assertEquals(4.0, $profile->fresh()->rating);

        $this->assertNull($this->withToken($this->riderToken)->getJson('/api/v1/rider/trips/current')->json('data'));
        $this->assertCount(1, $this->withToken($this->riderToken)->getJson('/api/v1/rider/trips')->json('data'));
        $this->assertSame(4165, $this->withToken($nearToken)->getJson('/api/v1/driver/state')->json('today.earnings'));
    }

    public function test_declined_or_expired_offer_goes_to_the_next_driver(): void
    {
        [$first, $firstToken] = $this->driver('boda', 1, '255754000001');
        [$second, $secondToken] = $this->driver('boda', 2, '255754000002');
        [$third] = $this->driver('boda', 3, '255754000003');
        $trip = $this->request()->json('data');

        $this->withToken($firstToken)->postJson('/api/v1/driver/offers/'.TripOffer::first()->id.'/decline')->assertOk();
        $offer = TripOffer::where('status', 'sent')->firstOrFail();
        $this->assertSame($second->id, $offer->driver_id);

        // the second driver lets it run out; the rider's polling moves it on
        $this->travel(20)->seconds();
        $this->withToken($this->riderToken)->getJson("/api/v1/rider/trips/{$trip['id']}")->assertOk();
        $this->assertSame('expired', $offer->fresh()->status);
        $this->assertSame($third->id, TripOffer::where('status', 'sent')->value('driver_id'));

        // an expired offer cannot be accepted
        $this->withToken($secondToken)->postJson("/api/v1/driver/offers/{$offer->id}/accept")->assertStatus(422);
        $this->assertLessThan(100, $second->driverProfile->fresh()->acceptance_rate);
    }

    public function test_two_drivers_cannot_take_one_trip(): void
    {
        [$a, $aToken] = $this->driver('boda', 1, '255754000001');
        [, $bToken] = $this->driver('boda', 2, '255754000002');
        $this->request();
        $offer = TripOffer::first();

        $this->withToken($bToken)->postJson("/api/v1/driver/offers/{$offer->id}/accept")->assertStatus(422); // not theirs
        $this->withToken($aToken)->postJson("/api/v1/driver/offers/{$offer->id}/accept")->assertOk();
        $this->withToken($aToken)->postJson("/api/v1/driver/offers/{$offer->id}/accept")->assertStatus(422); // twice
        $this->assertSame($a->id, Trip::first()->driver_id);
    }

    public function test_busy_offline_and_stale_drivers_get_no_offers(): void
    {
        [$busy] = $this->driver('boda', 1, '255754000001');
        Trip::create(['code' => 'ORBUSY01', 'rider_id' => $this->rider->id, 'driver_id' => $busy->id, 'vehicle_category_id' => 1,
            'status' => 'in_progress', 'pickup_lat' => 0, 'pickup_lng' => 0, 'pickup_address' => 'x', 'dropoff_lat' => 0, 'dropoff_lng' => 0,
            'dropoff_address' => 'y', 'estimated_fare' => 1000]);
        [$off] = $this->driver('boda', 1, '255754000002');
        $off->driverProfile->update(['is_online' => false]);
        [$stale] = $this->driver('boda', 1, '255754000003');
        $stale->driverProfile->update(['last_seen_at' => now()->subMinutes(5)]);
        $this->driver('boda', 20, '255754000004'); // too far

        $other = User::create(['name' => 'B', 'phone' => '255712000999']);
        $other->riderProfile()->create();
        $this->riderToken = $other->createToken('t', ['rider'])->plainTextToken;
        // nobody free: told at once, no trip is made
        $this->request()->assertStatus(422)->assertJsonValidationErrors('driver')
            ->assertJsonPath('errors.driver.0', fn ($m) => str_contains($m, 'Hakuna dereva aliyepatikana'));
        $this->assertSame(0, Trip::where('rider_id', $other->id)->count());
        $this->assertSame(0, TripOffer::count());
    }

    public function test_no_driver_found_after_the_wait(): void
    {
        $this->driver(); // online, but never answers
        $trip = $this->request()->assertOk()->json('data');
        $this->travel(3)->minutes();
        $this->withToken($this->riderToken)->getJson("/api/v1/rider/trips/{$trip['id']}")->assertOk()->assertJson(['data' => ['status' => 'no_driver_found']]);
    }

    public function test_rider_cancel_and_fee_after_arrival(): void
    {
        [, $token] = $this->driver();
        $trip = $this->request()->json('data');
        $this->withToken($token)->postJson('/api/v1/driver/offers/'.TripOffer::first()->id.'/accept');
        $this->withToken($token)->postJson("/api/v1/driver/trips/{$trip['id']}/arrived");

        $this->withToken($this->riderToken)->postJson("/api/v1/rider/trips/{$trip['id']}/cancel", ['reason' => 'Changed my mind'])
            ->assertOk()->assertJson(['data' => ['status' => 'cancelled', 'cancellation_fee' => 500, 'cancelled_by' => 'rider']]);
        $this->withToken($token)->getJson("/api/v1/driver/trips/{$trip['id']}")->assertOk()->assertJson(['data' => ['status' => 'cancelled', 'rider' => ['phone' => null]]]);
        $this->withToken($token)->postJson("/api/v1/driver/trips/{$trip['id']}/start")->assertStatus(422);
    }

    public function test_cancelling_while_searching_closes_the_offer(): void
    {
        $this->driver();
        $trip = $this->request()->json('data');
        $this->withToken($this->riderToken)->postJson("/api/v1/rider/trips/{$trip['id']}/cancel")->assertOk()->assertJson(['data' => ['cancellation_fee' => 0]]);
        $this->assertSame('cancelled', TripOffer::first()->status);
        Event::assertDispatched(OfferClosed::class);
    }

    public function test_driver_cancel_finds_another_driver(): void
    {
        [$a, $aToken] = $this->driver('boda', 1, '255754000001');
        [$b] = $this->driver('boda', 2, '255754000002');
        $trip = $this->request()->json('data');
        $this->withToken($aToken)->postJson('/api/v1/driver/offers/'.TripOffer::first()->id.'/accept');

        $this->withToken($aToken)->postJson("/api/v1/driver/trips/{$trip['id']}/cancel")->assertOk();
        $this->assertSame('searching', Trip::first()->status);
        $this->assertSame($b->id, TripOffer::where('status', 'sent')->value('driver_id'));
    }

    public function test_rules(): void
    {
        $this->driver('boda', 1, '255754000077');
        $first = $this->request()->assertOk()->json('data.id');
        // the same request again (double tap, retry after a timeout): the same trip, no error
        $this->assertSame($first, $this->request()->assertOk()->json('data.id'));
        $this->assertSame(1, Trip::count());
        // a different trip while one is going on: refused
        $this->withToken($this->riderToken)->postJson('/api/v1/rider/trips', [
            'pickup' => ['lat' => -6.8163, 'lng' => 39.2803, 'address' => 'Posta'],
            'dropoff' => ['lat' => -6.80, 'lng' => 39.27, 'address' => 'Kariakoo'],
            'vehicle_category_id' => VehicleCategory::where('code', 'boda')->value('id'),
        ])->assertStatus(422)->assertJsonValidationErrors('trip');

        [$driver, $token] = $this->driver('boda', 1, '255754000078');
        $driver->driverProfile->update(['status' => 'suspended']);
        $this->withToken($token)->getJson('/api/v1/driver/state')->assertForbidden();

        $other = User::create(['name' => 'Other', 'phone' => '255713000000']);
        $otherToken = $other->createToken('t', ['rider'])->plainTextToken;
        $this->withToken($otherToken)->getJson('/api/v1/rider/trips/'.Trip::first()->id)->assertNotFound();
    }

    public function test_driver_goes_online_and_offline(): void
    {
        [$driver, $token] = $this->driver();
        $driver->driverProfile->update(['is_online' => false]);
        $this->withToken($token)->postJson('/api/v1/driver/online', ['online' => true])->assertStatus(422); // needs a position
        $this->withToken($token)->postJson('/api/v1/driver/online', ['online' => true, 'lat' => -6.8, 'lng' => 39.28])->assertOk();
        $this->assertTrue($driver->driverProfile->fresh()->is_online);
        $this->withToken($token)->postJson('/api/v1/driver/online', ['online' => false])->assertOk();
        $this->assertFalse($driver->driverProfile->fresh()->is_online);

        $this->withToken($this->riderToken)->getJson('/api/v1/rider/drivers-nearby?lat=-6.81&lng=39.28')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_realtime_settings(): void
    {
        $this->withToken($this->riderToken)->getJson('/api/v1/realtime')->assertOk()->assertJsonStructure(['key', 'host', 'port', 'scheme', 'auth_path']);
    }

    public function test_each_limit_has_its_own_count(): void
    {
        $this->driver();
        // a rider moving the map and typing a lot first
        for ($i = 0; $i < 12; $i++) {
            $this->withToken($this->riderToken)->getJson('/api/v1/rider/drivers-nearby?lat=-6.81&lng=39.28')->assertOk();
        }
        $this->request()->assertOk(); // not blocked by the map calls

        for ($i = 0; $i < 30; $i++) {
            $this->withToken($this->riderToken)->getJson('/api/v1/rider/drivers-nearby?lat=-6.81&lng=39.28');
        }
        $this->withToken($this->riderToken)->getJson('/api/v1/rider/drivers-nearby?lat=-6.81&lng=39.28')
            ->assertStatus(429)->assertJsonPath('message', fn ($m) => str_contains($m, 'Umejaribu mara nyingi'));
    }
}
