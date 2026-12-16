<?php

namespace Tests\Feature;

use App\Events\DriverMoved;
use App\Events\TripChanged;
use App\Events\TripMessageSent;
use App\Models\Trip;
use App\Models\TripOffer;
use App\Models\User;
use App\Models\VehicleCategory;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class InTripTest extends TestCase
{
    use RefreshDatabase;

    private string $riderToken;

    private string $driverToken;

    private User $driver;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        config(['ride.maps.driver' => 'osm']);
        Queue::fake();
        Event::fake([TripChanged::class, DriverMoved::class, TripMessageSent::class]);
        // Every route: 8.5 km / 20 min, except legs that end at the new destination (12 km / 30 min).
        Http::fake(function ($request) {
            $long = str_contains($request->url(), '39.1');

            return Http::response(['code' => 'Ok', 'routes' => [[
                'distance' => $long ? 12000 : 8500, 'duration' => $long ? 1800 : 1200,
                'geometry' => ['coordinates' => [[39.2803, -6.8163], [39.2207, -6.7728]]],
            ]]]);
        });

        $rider = User::create(['name' => 'Asha', 'phone' => '255712345678']);
        $rider->riderProfile()->create();
        $this->riderToken = $rider->createToken('t', ['rider'])->plainTextToken;

        $this->driver = User::create(['name' => 'Juma', 'phone' => '255754000001', 'role' => 'driver']);
        $profile = $this->driver->driverProfile()->create([
            'status' => 'approved', 'is_online' => true, 'last_lat' => -6.81, 'last_lng' => 39.2803, 'last_seen_at' => now(),
        ]);
        $profile->vehicles()->create(['vehicle_category_id' => 1, 'plate_no' => 'MC001AAA', 'status' => 'approved', 'is_current' => true]);
        $this->driverToken = $this->driver->createToken('t', ['driver'])->plainTextToken;
    }

    private function rider() { return $this->withToken($this->riderToken); }

    private function drv() { return $this->withToken($this->driverToken); }

    private function start(array $stops = []): array
    {
        $trip = $this->rider()->postJson('/api/v1/rider/trips', [
            'pickup' => ['lat' => -6.8163, 'lng' => 39.2803, 'address' => 'Posta'],
            'stops' => $stops,
            'dropoff' => ['lat' => -6.7728, 'lng' => 39.2207, 'address' => 'Mlimani City'],
            'vehicle_category_id' => VehicleCategory::where('code', 'boda')->value('id'),
        ])->assertOk()->json('data');
        $this->drv()->postJson('/api/v1/driver/offers/'.TripOffer::firstOrFail()->id.'/accept')->assertOk();

        return $trip;
    }

    public function test_eta_while_driver_comes_and_during_the_ride(): void
    {
        $trip = $this->start();
        // known right after accepting (from the driver's last position)
        $this->assertSame(1200, $this->rider()->getJson("/api/v1/rider/trips/{$trip['id']}")->json('data.eta_s'));

        $this->travel(10)->seconds();
        $this->assertSame(1190, $this->rider()->getJson("/api/v1/rider/trips/{$trip['id']}")->json('data.eta_s')); // counts down

        $this->travel(40)->seconds();
        $this->drv()->postJson('/api/v1/driver/location', ['lat' => -6.8162, 'lng' => 39.2803])->assertOk(); // ~10 m away
        Event::assertDispatched(DriverMoved::class, fn ($e) => $e->etaS === 0);

        $this->drv()->postJson("/api/v1/driver/trips/{$trip['id']}/arrived");
        $this->assertNull($this->rider()->getJson("/api/v1/rider/trips/{$trip['id']}")->json('data.eta_s'));

        // the ride starts: counted again, now to the destination
        $this->drv()->postJson("/api/v1/driver/trips/{$trip['id']}/start")->assertJsonPath('data.eta_s', 1200);
    }

    public function test_chat(): void
    {
        $trip = $this->start();
        $this->rider()->postJson("/api/v1/trips/{$trip['id']}/messages", ['body' => 'Niko getini'])->assertOk();
        Event::assertDispatched(TripMessageSent::class);

        $this->assertSame(1, $this->drv()->getJson('/api/v1/driver/state')->json('trip.unread'));
        $this->drv()->getJson("/api/v1/trips/{$trip['id']}/messages")->assertOk()->assertJsonPath('data.0.body', 'Niko getini');
        $this->assertSame(0, $this->drv()->getJson('/api/v1/driver/state')->json('trip.unread')); // read now

        $this->drv()->postJson("/api/v1/trips/{$trip['id']}/messages", ['body' => 'Nakuja dakika 2'])->assertOk();
        $this->assertCount(2, $this->rider()->getJson("/api/v1/trips/{$trip['id']}/messages")->json('data'));

        // someone else's token, and after the trip: no
        $other = User::create(['name' => 'X', 'phone' => '255713000000']);
        $this->withToken($other->createToken('t', ['rider'])->plainTextToken)->getJson("/api/v1/trips/{$trip['id']}/messages")->assertNotFound();
        foreach (['arrived', 'start', 'complete'] as $s) {
            $this->drv()->postJson("/api/v1/driver/trips/{$trip['id']}/{$s}");
        }
        $this->rider()->postJson("/api/v1/trips/{$trip['id']}/messages", ['body' => 'Asante'])->assertStatus(422);
    }

    public function test_stops(): void
    {
        $trip = $this->start([['lat' => -6.80, 'lng' => 39.27, 'address' => 'Kariakoo']]);
        $this->assertCount(1, $trip['stops']);
        $stop = $trip['stops'][0]['id'];

        $this->drv()->postJson("/api/v1/driver/trips/{$trip['id']}/stops/{$stop}/reached")->assertStatus(422); // not started
        $this->drv()->postJson("/api/v1/driver/trips/{$trip['id']}/arrived");
        $this->drv()->postJson("/api/v1/driver/trips/{$trip['id']}/start");
        $this->drv()->postJson("/api/v1/driver/trips/{$trip['id']}/stops/{$stop}/reached")->assertOk()->assertJsonPath('data.stops.0.reached', true);

        $this->rider()->postJson('/api/v1/rider/trips', [])->assertStatus(422);
        $three = array_fill(0, 3, ['lat' => -6.8, 'lng' => 39.27, 'address' => 'x']);
        $this->rider()->postJson('/api/v1/rider/trips', ['stops' => $three])->assertJsonValidationErrors('stops');
    }

    public function test_change_destination_reprices_the_trip(): void
    {
        $trip = $this->start();
        $this->assertSame(4900, $trip['fare']);

        $new = $this->rider()->postJson("/api/v1/rider/trips/{$trip['id']}/destination", ['lat' => -6.75, 'lng' => 39.15, 'address' => 'Mbezi'])
            ->assertOk()->json('data');
        // 500 + 400 x 12 + 50 x 30 = 6,800
        $this->assertSame(6800, $new['fare']);
        $this->assertSame('Mbezi', $new['dropoff']['address']);
        $this->assertSame(1, $new['destination_changes']);
        $this->assertSame('Mbezi', $this->drv()->getJson("/api/v1/driver/trips/{$trip['id']}")->json('data.dropoff.address'));

        // outside the city
        $this->rider()->postJson("/api/v1/rider/trips/{$trip['id']}/destination", ['lat' => -3.37, 'lng' => 36.69, 'address' => 'Arusha'])
            ->assertJsonValidationErrors('dropoff');
        // at most three changes
        for ($i = 0; $i < 2; $i++) {
            $this->rider()->postJson("/api/v1/rider/trips/{$trip['id']}/destination", ['lat' => -6.75, 'lng' => 39.15, 'address' => 'Mbezi'])->assertOk();
        }
        $this->rider()->postJson("/api/v1/rider/trips/{$trip['id']}/destination", ['lat' => -6.75, 'lng' => 39.15, 'address' => 'Mbezi'])->assertStatus(422);
    }

    public function test_receipt(): void
    {
        Log::spy();
        $trip = $this->start();
        $this->rider()->getJson("/api/v1/rider/trips/{$trip['id']}/receipt")->assertNotFound(); // not finished
        foreach (['arrived', 'start', 'complete'] as $s) {
            $this->drv()->postJson("/api/v1/driver/trips/{$trip['id']}/{$s}")->assertOk();
        }

        $this->rider()->getJson("/api/v1/rider/trips/{$trip['id']}/receipt")->assertOk()->assertJson(['data' => [
            'total' => 4900, 'driver' => 'Juma', 'plate_no' => 'MC001AAA', 'distance_km' => 8.5,
            'breakdown' => ['base' => 500, 'distance' => 3400, 'time' => 1000, 'minimum_applied' => false, 'total' => 4900],
        ]]);
        Log::shouldHaveReceived('info')->withArgs(fn ($m) => str_contains($m, 'SMS to 255712345678') && str_contains($m, 'TZS 4,900'));

        $admin = User::create(['name' => 'Ops', 'email' => 'ops@test.tz', 'role' => 'operations', 'password' => 'secret123']);
        $this->actingAs($admin)->get(route('admin.trips.receipt', $trip['id']))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->actingAs($admin)->get(route('admin.trips.show', $trip['id']))->assertOk()->assertSee('Receipt (PDF)');
    }
}
