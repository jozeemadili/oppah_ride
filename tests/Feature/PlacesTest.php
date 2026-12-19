<?php

namespace Tests\Feature;

use App\Models\Place;
use App\Models\User;
use App\Models\Zone;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\NjombeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PlacesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private string $rider;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->seed(NjombeSeeder::class);
        config(['ride.maps.driver' => 'osm']);
        $this->admin = User::create(['name' => 'Ops', 'email' => 'ops@test.tz', 'role' => 'operations', 'password' => 'secret123']);
        $u = User::create(['name' => 'Asha', 'phone' => '255712345678']);
        $u->riderProfile()->create();
        $this->rider = $u->createToken('t', ['rider'])->plainTextToken;
    }

    /** An approved boda driver online in Njombe town. */
    private function njombeDriver(): \App\Models\DriverProfile
    {
        $user = User::create(['name' => 'Njombe Boda', 'phone' => '255754111222', 'role' => 'driver']);
        $profile = $user->driverProfile()->create(['status' => 'approved', 'is_online' => true, 'last_lat' => -9.3370, 'last_lng' => 34.7700, 'last_seen_at' => now()]);
        $profile->vehicles()->create(['vehicle_category_id' => 1, 'plate_no' => 'MC1222', 'make' => 'TVS', 'colour' => 'Red', 'status' => 'approved', 'is_current' => true]);

        return $profile;
    }

    private function stand(): Place
    {
        $this->actingAs($this->admin)->post(route('admin.places.store'), [
            'name' => 'Stendi Kuu Njombe', 'aliases' => 'Stand,  Stendi ya mabasi, Stand', 'category' => 'stand',
            'lat' => -9.3365, 'lng' => 34.7705, 'description' => '', 'active' => 1,
        ])->assertRedirect()->assertSessionHasNoErrors();

        return Place::sole();
    }

    public function test_njombe_is_a_city_with_fares(): void
    {
        $njombe = Zone::where('name', 'Njombe')->sole();
        $this->assertTrue($njombe->active);
        $this->assertSame(5, $njombe->fareRules()->count());
        $this->assertSame($njombe->id, Zone::at(-9.335, 34.77)->id);
        $this->seed(NjombeSeeder::class); // again: nothing duplicated
        $this->assertSame(1, Zone::where('name', 'Njombe')->count());
    }

    public function test_admin_adds_a_place_and_riders_find_it_first(): void
    {
        $place = $this->stand();
        $this->assertSame('Stand, Stendi ya mabasi', $place->aliases);
        $this->assertSame('Njombe', $place->zone->name);

        $osm = Http::response([
            ['name' => 'Njombe Bus Stand', 'lat' => '-9.33652', 'lon' => '34.77049', 'address' => []],   // same spot: dropped
            ['name' => 'Stand Road', 'lat' => '-9.3400', 'lon' => '34.7800', 'address' => []],
        ]);
        Http::fake(['nominatim.openstreetmap.org/*' => function () use (&$osm) { return $osm; }]);
        $res = $this->withToken($this->rider)->getJson('/api/v1/places/search?q=stand&lat=-9.33&lng=34.77')->assertOk()->json('data');
        $this->assertSame(['Stendi Kuu Njombe', 'Stand Road'], array_column($res, 'name'));
        $this->assertSame(['oppah', 'map'], array_column($res, 'source'));

        // by another name, and when the public map is down
        $osm = Http::response('', 500);
        $this->withToken($this->rider)->getJson('/api/v1/places/search?q=mabasi')->assertOk()->assertJsonPath('data.0.name', 'Stendi Kuu Njombe');

        // a pin dropped next to it takes its name
        $this->withToken($this->rider)->getJson('/api/v1/places/reverse?lat=-9.3367&lng=34.7706')->assertOk()
            ->assertJsonPath('data.name', 'Stendi Kuu Njombe')->assertJsonPath('data.lat', -9.3367);

        // popular in Njombe; nothing in Dar
        $this->withToken($this->rider)->getJson('/api/v1/places/popular?lat=-9.34&lng=34.77')->assertJsonPath('data.0.name', 'Stendi Kuu Njombe');
        $this->withToken($this->rider)->getJson('/api/v1/places/popular?lat=-6.8&lng=39.28')->assertJsonCount(0, 'data');

        // switched off: gone from the apps
        $this->actingAs($this->admin)->post(route('admin.places.update', $place), $place->only(['name', 'category', 'lat', 'lng']) + ['active' => 0]);
        $osm = Http::response([]);
        $this->withToken($this->rider)->getJson('/api/v1/places/search?q=stendi')->assertJsonCount(0, 'data');
    }

    public function test_csv_import_and_pages(): void
    {
        $csv = "\xEF\xBB\xBFname,lat,lng,category,aliases,description\n"
            ."Soko Kuu Njombe,-9.3341,34.7682,market,\"Sokoni, Market\",\n"
            ."Hospitali ya Kibena,-9.3201,34.7552,hospital,,Kibena\n"
            ."Swapped,34.77,-9.33,other,,\n"
            ."Ofisi ya Oppah,-6.8163,39.2803,office,,Posta\n";
        $this->actingAs($this->admin)->post(route('admin.places.import'), [
            'file' => UploadedFile::fake()->createWithContent('places.csv', $csv),
        ])->assertSessionHas('error', fn ($m) => str_contains($m, '3 added') && str_contains($m, 'rows (no name or coordinates outside Tanzania): 4'));
        $this->assertSame(['Dar es Salaam', 'Njombe', 'Njombe'], Place::with('zone')->get()->map(fn ($p) => $p->zone->name)->sort()->values()->all());
        $this->assertSame('Sokoni, Market', Place::where('name', 'Soko Kuu Njombe')->value('aliases'));

        $this->actingAs($this->admin)->get(route('admin.places.index'))->assertOk()->assertSee('Soko Kuu Njombe')->assertSee('Add a place');
        $this->actingAs($this->admin)->get(route('admin.places.create', ['lat' => -9.33, 'lng' => 34.77]))->assertOk()->assertSee('-9.33');
        $this->actingAs($this->admin)->get(route('admin.places.edit', Place::first()))->assertOk()->assertSee('Delete this place');
        $out = $this->actingAs($this->admin)->get(route('admin.places.index', ['export' => 'csv']))->streamedContent();
        $this->assertStringContainsString('Hospitali ya Kibena', $out);

        $finance = User::create(['name' => 'F', 'email' => 'f@test.tz', 'role' => 'finance', 'password' => 'secret123']);
        $this->actingAs($finance)->get(route('admin.places.index'))->assertForbidden();
    }

    public function test_trips_from_a_place_count_as_uses(): void
    {
        $place = $this->stand();
        Http::fake(['router.project-osrm.org/*' => Http::response(['code' => 'Ok', 'routes' => [[
            'distance' => 3000, 'duration' => 600, 'geometry' => ['coordinates' => [[34.7705, -9.3365], [34.7552, -9.3201]]],
        ]]])]);
        \Illuminate\Support\Facades\Queue::fake();
        \Illuminate\Support\Facades\Event::fake();
        $this->njombeDriver();
        $this->withToken($this->rider)->postJson('/api/v1/rider/trips', [
            'pickup' => ['lat' => -9.33652, 'lng' => 34.77052, 'address' => 'Stendi Kuu Njombe'],
            'dropoff' => ['lat' => -9.3201, 'lng' => 34.7552, 'address' => 'Kibena'],
            'vehicle_category_id' => 1,
        ])->assertOk();
        $this->assertSame(1, $place->fresh()->uses);
    }

    public function test_riders_suggest_a_place_and_staff_add_it(): void
    {
        $sent = $this->withToken($this->rider)->postJson('/api/v1/places/suggest', [
            'name' => 'Kanisa la Mtakatifu Yosefu', 'category' => 'worship', 'note' => 'Lango kuu', 'lat' => -9.3301, 'lng' => 34.7712, 'accuracy_m' => 7.6,
        ])->assertOk()->assertJsonPath('data.status', 'pending');
        $this->withToken($this->rider)->postJson('/api/v1/places/suggest', ['name' => 'Ulaya', 'category' => 'other', 'lat' => 51.5, 'lng' => -0.1])->assertUnprocessable();
        $this->withToken($this->rider)->postJson('/api/v1/places/suggest', ['name' => 'X', 'category' => 'nope', 'lat' => -9.33, 'lng' => 34.77])->assertJsonValidationErrors(['name', 'category']);

        $s = \App\Models\PlaceSuggestion::sole();
        $this->assertSame('Njombe', $s->zone->name);
        $this->assertSame('rider', $s->app);
        $this->assertSame(8, $s->accuracy_m);
        // not public until staff check it
        Http::fake(['nominatim.openstreetmap.org/*' => Http::response([])]);
        $this->withToken($this->rider)->getJson('/api/v1/places/search?q=yosefu&lat=-9.33&lng=34.77')->assertJsonCount(0, 'data');

        $this->actingAs($this->admin)->get(route('admin.places.suggestions'))->assertOk()->assertSee('Kanisa la Mtakatifu Yosefu')->assertSee('Waiting (1)');
        $this->actingAs($this->admin)->get(route('admin.places.create', ['suggestion' => $s->id]))->assertOk()->assertSee('Kanisa la Mtakatifu Yosefu')->assertSee('name="suggestion_id"', false);
        $this->actingAs($this->admin)->post(route('admin.places.store'), [
            'name' => 'Kanisa Katoliki Mt. Yosefu', 'category' => 'worship', 'lat' => -9.33012, 'lng' => 34.77118, 'active' => 1, 'suggestion_id' => $s->id,
        ])->assertRedirect(route('admin.places.suggestions'));

        $this->assertSame('approved', $s->fresh()->status);
        $this->assertSame(Place::sole()->id, $s->fresh()->place_id);
        $this->withToken($this->rider)->getJson('/api/v1/places/search?q=yosefu&lat=-9.33&lng=34.77')->assertJsonPath('data.0.source', 'oppah');
        $this->withToken($this->rider)->getJson('/api/v1/places/suggestions')->assertJsonPath('data.0.status', 'approved');
    }

    public function test_staff_turn_down_a_suggestion_and_drivers_can_suggest(): void
    {
        $d = User::create(['name' => 'Juma', 'phone' => '255712000111']);
        $token = $d->createToken('t', ['driver'])->plainTextToken;
        $this->withToken($token)->postJson('/api/v1/places/suggest', ['name' => 'Kwa Mama Ntilie', 'category' => 'food', 'lat' => -9.34, 'lng' => 34.77])->assertOk();
        $s = \App\Models\PlaceSuggestion::sole();
        $this->assertSame('driver', $s->app);

        $this->actingAs($this->admin)->post(route('admin.places.suggestions.reject', $s), ['review_note' => 'Duplicate'])->assertRedirect();
        $this->assertSame('rejected', $s->fresh()->status);
        $this->assertSame(0, Place::count());
        $this->withToken($token)->getJson('/api/v1/places/suggestions')->assertJsonPath('data.0.review_note', 'Duplicate');
    }

    public function test_a_stuck_search_does_not_block_a_new_request(): void
    {
        Http::fake(['router.project-osrm.org/*' => Http::response(['code' => 'Ok', 'routes' => [['distance' => 3000, 'duration' => 400, 'geometry' => ['coordinates' => [[34.7705, -9.3365], [34.76, -9.32]]]]]])]);
        $trip = ['pickup' => ['lat' => -9.3365, 'lng' => 34.7705, 'address' => 'Stand'], 'dropoff' => ['lat' => -9.3200, 'lng' => 34.7600, 'address' => 'Hospital'], 'vehicle_category_id' => 1];
        $driver = $this->njombeDriver(); // online, but never answers
        $first = $this->withToken($this->rider)->postJson('/api/v1/rider/trips', $trip)->assertOk()->json('data.id');
        // straight away: still looking, so the same request gets the same trip back
        $this->assertSame($first, $this->withToken($this->rider)->postJson('/api/v1/rider/trips', $trip)->assertOk()->json('data.id'));

        // the app timed out and the rider tries again minutes later: the old search ends, the new one starts
        $this->travel(3)->minutes();
        $driver->update(['last_seen_at' => now()]);
        $second = $this->withToken($this->rider)->postJson('/api/v1/rider/trips', $trip)->assertOk()->json('data.id');
        $this->assertNotSame($first, $second);
        $this->assertSame('no_driver_found', \App\Models\Trip::find($first)->status);

        // the per-minute job does the same with nobody asking
        $this->travel(3)->minutes();
        $this->artisan('trips:tick')->assertOk();
        $this->assertSame('no_driver_found', \App\Models\Trip::find($second)->status);
    }
}
