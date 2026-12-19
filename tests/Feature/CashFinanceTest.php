<?php

namespace Tests\Feature;

use App\Models\DriverProfile;
use App\Models\LedgerEntry;
use App\Models\Trip;
use App\Models\TripOffer;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class CashFinanceTest extends TestCase
{
    use RefreshDatabase;

    private User $rider;

    private string $riderToken;

    private User $driver;

    private string $driverToken;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        config(['ride.maps.driver' => 'osm', 'ride.finance.debt_limit' => 10000, 'ride.finance.warn_at' => 5000]);
        Queue::fake();
        Event::fake();
        Http::fake(['router.project-osrm.org/*' => Http::response(['code' => 'Ok', 'routes' => [[
            'distance' => 8500, 'duration' => 1200, 'geometry' => ['coordinates' => [[39.2803, -6.8163], [39.2207, -6.7728]]],
        ]]])]);

        $this->rider = User::create(['name' => 'Asha', 'phone' => '255712345678']);
        $this->rider->riderProfile()->create();
        $this->riderToken = $this->rider->createToken('t', ['rider'])->plainTextToken;

        $this->driver = User::create(['name' => 'Juma', 'phone' => '255754000001', 'role' => 'driver']);
        $p = $this->driver->driverProfile()->create(['status' => 'approved', 'is_online' => true, 'last_lat' => -6.81, 'last_lng' => 39.2803, 'last_seen_at' => now()]);
        $p->vehicles()->create(['vehicle_category_id' => 1, 'plate_no' => 'MC001AAA', 'status' => 'approved', 'is_current' => true]);
        $this->driverToken = $this->driver->createToken('t', ['driver'])->plainTextToken;
    }

    private function profile(): DriverProfile { return $this->driver->driverProfile->fresh(); }

    private function request(): int
    {
        return $this->withToken($this->riderToken)->postJson('/api/v1/rider/trips', [
            'pickup' => ['lat' => -6.8163, 'lng' => 39.2803, 'address' => 'Posta'],
            'dropoff' => ['lat' => -6.7728, 'lng' => 39.2207, 'address' => 'Mlimani City'],
            'vehicle_category_id' => 1,
        ])->assertOk()->json('data.id');
    }

    private function ride(array $steps = ['arrived', 'start', 'complete']): int
    {
        $id = $this->request();
        $this->withToken($this->driverToken)->postJson('/api/v1/driver/offers/'.TripOffer::where('trip_id', $id)->value('id').'/accept')->assertOk();
        foreach ($steps as $s) {
            $this->withToken($this->driverToken)->postJson("/api/v1/driver/trips/{$id}/{$s}")->assertOk();
        }

        return $id;
    }

    public function test_commission_goes_to_the_ledger(): void
    {
        $this->ride();
        $this->assertSame(-735, $this->profile()->balance);
        $entry = LedgerEntry::sole();
        $this->assertSame(['commission', -735, -735], [$entry->type, $entry->amount, $entry->balance_after]);

        $e = $this->withToken($this->driverToken)->getJson('/api/v1/driver/earnings')->assertOk()->json();
        $this->assertSame(['trips' => 1, 'fares' => 4900, 'commission' => 735, 'earnings' => 4165], $e['today']);
        $this->assertSame('commission', $e['entries'][0]['type']);
        $this->assertSame(735, $this->withToken($this->driverToken)->getJson('/api/v1/driver/state')->json('debt.owed'));
    }

    public function test_cancellation_fee_is_paid_on_the_next_trip(): void
    {
        $first = $this->ride(['arrived']);
        $this->withToken($this->riderToken)->postJson("/api/v1/rider/trips/{$first}/cancel")->assertOk()->assertJsonPath('data.cancellation_fee', 500);
        $this->assertSame(500, $this->profile()->balance);            // the driver who waited earns it
        $this->assertSame(-500, $this->rider->riderProfile->fresh()->balance);

        // shown before the next request, and collected with it
        $this->withToken($this->riderToken)->postJson('/api/v1/rider/fare-estimate', [
            'pickup' => ['lat' => -6.8163, 'lng' => 39.2803], 'dropoff' => ['lat' => -6.7728, 'lng' => 39.2207],
        ])->assertJsonPath('owed_fees', 500);
        $second = $this->request();
        $this->withToken($this->driverToken)->postJson('/api/v1/driver/offers/'.TripOffer::where('trip_id', $second)->value('id').'/accept');
        $this->assertSame(5400, $this->withToken($this->driverToken)->getJson("/api/v1/driver/trips/{$second}")->json('data.collect'));
        foreach (['arrived', 'start', 'complete'] as $s) {
            $this->withToken($this->driverToken)->postJson("/api/v1/driver/trips/{$second}/{$s}");
        }

        $this->assertSame(0, $this->rider->riderProfile->fresh()->balance);
        $this->assertSame(500 - 735 - 500, $this->profile()->balance); // earned 500, owes commission and the fee it collected
        $this->withToken($this->riderToken)->getJson("/api/v1/rider/trips/{$second}/receipt")->assertJson(['data' => ['total' => 4900, 'previous_fees' => 500, 'paid' => 5400]]);
    }

    public function test_driver_over_the_limit_gets_no_trips_until_paid(): void
    {
        $this->driver->driverProfile->update(['balance' => -10000]);
        $other = User::create(['name' => 'B', 'phone' => '255712000111']);
        $other->riderProfile()->create();
        $this->riderToken = $other->createToken('t', ['rider'])->plainTextToken;

        // the only driver owes too much: the rider is told at once that nobody is free
        $this->withToken($this->riderToken)->postJson('/api/v1/rider/trips', [
            'pickup' => ['lat' => -6.8163, 'lng' => 39.2803, 'address' => 'Posta'],
            'dropoff' => ['lat' => -6.7728, 'lng' => 39.2207, 'address' => 'Mlimani City'],
            'vehicle_category_id' => 1,
        ])->assertStatus(422)->assertJsonValidationErrors('driver');
        $this->assertSame(0, TripOffer::count());
        $this->withToken($this->driverToken)->getJson('/api/v1/driver/state')->assertJsonPath('debt.blocked', true);
        $this->driver->driverProfile->update(['is_online' => false]);
        $this->withToken($this->driverToken)->postJson('/api/v1/driver/online', ['online' => true, 'lat' => -6.81, 'lng' => 39.28])
            ->assertStatus(422)->assertJsonValidationErrors('online');

        // Finance records a payment: unblocked
        $finance = User::create(['name' => 'Fin', 'email' => 'fin@test.tz', 'role' => 'finance', 'password' => 'secret123']);
        $this->actingAs($finance)->post(route('admin.finance.payment', $this->profile()), ['amount' => 6000, 'method' => 'mpesa', 'reference' => 'qx12abc'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(-4000, $this->profile()->balance);
        $payment = LedgerEntry::where('type', 'payment')->sole();
        $this->assertSame(['QX12ABC', $finance->id], [$payment->reference, $payment->recorded_by]);
        $this->withToken($this->driverToken)->postJson('/api/v1/driver/online', ['online' => true, 'lat' => -6.81, 'lng' => 39.28])->assertOk();

        // the same mobile money reference twice is refused
        $this->actingAs($finance)->post(route('admin.finance.payment', $this->profile()), ['amount' => 6000, 'method' => 'mpesa', 'reference' => 'QX12ABC'])
            ->assertSessionHasErrors('reference');
        // mobile money needs a reference; office cash does not
        $this->actingAs($finance)->post(route('admin.finance.payment', $this->profile()), ['amount' => 1000, 'method' => 'airtel'])->assertSessionHasErrors('reference');
        $this->actingAs($finance)->post(route('admin.finance.payment', $this->profile()), ['amount' => 1000, 'method' => 'cash_office'])->assertSessionHasNoErrors();
        $this->assertSame(-3000, $this->profile()->balance);
    }

    public function test_finance_pages_and_roles(): void
    {
        $this->ride();
        $finance = User::create(['name' => 'Fin', 'email' => 'fin@test.tz', 'role' => 'finance', 'password' => 'secret123']);
        $this->actingAs($finance)->get(route('admin.finance.balances'))->assertOk()->assertSee('Juma')->assertSee('735');
        $this->actingAs($finance)->get(route('admin.finance.driver', $this->profile()))->assertOk()->assertSee('Commission')->assertSee('Record payment');
        $this->actingAs($finance)->get(route('admin.finance.payments'))->assertOk();
        $this->actingAs($finance)->get(route('admin.reports.revenue'))->assertOk()->assertSee('4,900')->assertSee('Boda');
        $this->actingAs($finance)->get(route('admin.reports.drivers'))->assertOk()->assertSee('Juma');
        $csv = $this->actingAs($finance)->get(route('admin.reports.revenue', ['export' => 'csv']))->assertOk()->streamedContent();
        $this->assertStringContainsString('4900,735,4165', $csv);
        $this->actingAs($finance)->get(route('admin.dashboard'))->assertOk()->assertSee('Commission owed by drivers');

        // only super admin corrects balances; support sees no finance at all
        $this->actingAs($finance)->post(route('admin.finance.adjustment', $this->profile()), ['amount' => 735, 'note' => 'Test fix'])->assertForbidden();
        $boss = User::create(['name' => 'Boss', 'email' => 'boss@test.tz', 'role' => 'super_admin', 'password' => 'secret123']);
        $this->actingAs($boss)->post(route('admin.finance.adjustment', $this->profile()), ['amount' => 735, 'note' => 'Promo week: no commission'])->assertRedirect();
        $this->assertSame(0, $this->profile()->balance);
        $support = User::create(['name' => 'Sup', 'email' => 'sup@test.tz', 'role' => 'support', 'password' => 'secret123']);
        $this->actingAs($support)->get(route('admin.finance.balances'))->assertForbidden();
    }

    public function test_payout_of_what_oppah_owes(): void
    {
        $this->driver->driverProfile->update(['balance' => 1500]);
        $finance = User::create(['name' => 'Fin', 'email' => 'fin@test.tz', 'role' => 'finance', 'password' => 'secret123']);
        $this->actingAs($finance)->post(route('admin.finance.payout', $this->profile()), ['amount' => 2000, 'method' => 'mpesa'])->assertSessionHasErrors('amount');
        $this->actingAs($finance)->post(route('admin.finance.payout', $this->profile()), ['amount' => 1500, 'method' => 'mpesa'])->assertSessionHasNoErrors();
        $this->assertSame(0, $this->profile()->balance);
    }
}
