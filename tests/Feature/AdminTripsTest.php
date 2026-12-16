<?php

namespace Tests\Feature;

use App\Models\Trip;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminTripsTest extends TestCase
{
    use RefreshDatabase;

    private Trip $trip;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $rider = User::create(['name' => 'Asha', 'phone' => '255712345678']);
        $rider->riderProfile()->create();
        $this->trip = Trip::create([
            'code' => 'ORTEST01', 'rider_id' => $rider->id, 'vehicle_category_id' => 1, 'zone_id' => 1, 'status' => 'searching',
            'pickup_lat' => -6.8163, 'pickup_lng' => 39.2803, 'pickup_address' => 'Posta',
            'dropoff_lat' => -6.7728, 'dropoff_lng' => 39.2207, 'dropoff_address' => 'Mlimani City',
            'estimated_distance_m' => 8500, 'estimated_fare' => 4900, 'route_polyline' => [[-6.8163, 39.2803], [-6.7728, 39.2207]],
        ]);
    }

    private function admin(string $role): User
    {
        return User::create(['name' => ucfirst($role), 'email' => "{$role}@test.tz", 'role' => $role, 'password' => 'secret123']);
    }

    public function test_pages_open(): void
    {
        $finance = $this->admin('finance'); // any admin can look
        $this->actingAs($finance)->get(route('admin.trips.index'))->assertOk()->assertSee('ORTEST01')->assertSee('Finding driver');
        $this->actingAs($finance)->get(route('admin.trips.index', ['q' => '0712']))->assertOk()->assertSee('ORTEST01');
        $this->actingAs($finance)->get(route('admin.trips.show', $this->trip))->assertOk()->assertSee('Mlimani City')->assertDontSee('Cancel trip');
        $this->actingAs($finance)->get(route('admin.trips.map'))->assertOk();
        $this->actingAs($finance)->getJson(route('admin.trips.map.data'))->assertOk()->assertJsonPath('waiting.0.code', 'ORTEST01');
        $this->actingAs($finance)->get(route('admin.dashboard'))->assertOk()->assertSee('ORTEST01');
    }

    public function test_support_cancels_a_trip(): void
    {
        $this->actingAs($this->admin('finance'))->post(route('admin.trips.cancel', $this->trip), ['reason' => 'Rider called support'])->assertForbidden();

        $support = $this->admin('support');
        $this->actingAs($support)->get(route('admin.trips.show', $this->trip))->assertSee('Cancel trip');
        $this->actingAs($support)->post(route('admin.trips.cancel', $this->trip), ['reason' => 'Rider called support'])->assertRedirect();
        $this->assertSame('cancelled', $this->trip->fresh()->status);
        $this->assertSame('admin', $this->trip->fresh()->cancelled_by);
    }
}
