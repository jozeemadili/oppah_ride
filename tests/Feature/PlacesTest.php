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
        $this->withToken($this->rider)->postJson('/api/v1/rider/trips', [
            'pickup' => ['lat' => -9.33652, 'lng' => 34.77052, 'address' => 'Stendi Kuu Njombe'],
            'dropoff' => ['lat' => -9.3201, 'lng' => 34.7552, 'address' => 'Kibena'],
            'vehicle_category_id' => 1,
        ])->assertOk();
        $this->assertSame(1, $place->fresh()->uses);
    }
}
