<?php

namespace Tests\Feature;

use App\Models\DriverProfile;
use App\Models\User;
use App\Services\Sms;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\FakeSms;
use Tests\TestCase;

class DriverOnboardingTest extends TestCase
{
    use RefreshDatabase;

    private FakeSms $sms;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        Storage::fake('local');
        $this->sms = new FakeSms();
        $this->app->instance(Sms::class, $this->sms);
    }

    private function driverToken(): string
    {
        $this->postJson('/api/v1/auth/otp/request', ['phone' => '0754000111', 'app' => 'driver'])->assertOk();

        return $this->postJson('/api/v1/auth/otp/verify', ['phone' => '0754000111', 'code' => $this->sms->lastCode(), 'app' => 'driver'])
            ->assertOk()->assertJson(['app' => 'driver', 'driver' => ['status' => 'incomplete']])->json('token');
    }

    private function completeApplication(string $token): void
    {
        $api = $this->withToken($token);
        $boda = \App\Models\VehicleCategory::where('code', 'boda')->value('id');
        $dar = \App\Models\Zone::value('id');

        $api->postJson('/api/v1/driver/onboarding/details', [
            'name' => 'Juma Hassan', 'licence_no' => 'TZ123456', 'nida_no' => '19900101123450000123', 'zone_id' => $dar,
        ])->assertOk()->assertJson(['driver' => ['details_done' => true]]);

        $api->postJson('/api/v1/driver/onboarding/vehicle', [
            'vehicle_category_id' => $boda, 'plate_no' => 'mc 123 abc', 'make' => 'Bajaj', 'model' => 'Boxer', 'colour' => 'Red',
        ])->assertOk()->assertJson(['driver' => ['vehicle_done' => true, 'vehicle' => ['plate_no' => 'MC123ABC']]]);

        foreach (['photo', 'licence', 'nida', 'vehicle_registration', 'insurance'] as $type) {
            $api->post('/api/v1/driver/onboarding/documents', [
                'type' => $type, 'file' => UploadedFile::fake()->image("{$type}.jpg"),
            ], ['Accept' => 'application/json'])->assertOk();
        }
    }

    public function test_driver_signs_up_and_admin_approves(): void
    {
        $token = $this->driverToken();

        // Cannot send an empty application.
        $this->withToken($token)->postJson('/api/v1/driver/onboarding/submit')->assertStatus(422);

        $this->completeApplication($token);
        $this->withToken($token)->getJson('/api/v1/driver/onboarding')
            ->assertOk()->assertJson(['driver' => ['can_submit' => true, 'missing_documents' => []]]);

        $this->withToken($token)->postJson('/api/v1/driver/onboarding/submit')
            ->assertOk()->assertJson(['driver' => ['status' => 'pending']]);

        // Locked while waiting for review.
        $this->withToken($token)->postJson('/api/v1/driver/onboarding/details', [
            'name' => 'Other', 'licence_no' => 'X', 'nida_no' => 'Y', 'zone_id' => 1,
        ])->assertStatus(422);

        $driver = DriverProfile::first();
        $this->assertCount(5, $driver->documents);
        Storage::disk('local')->assertExists($driver->documents->first()->file_path);

        $admin = User::create(['name' => 'Admin', 'email' => 'a@test.tz', 'role' => 'super_admin', 'password' => 'secret123']);
        $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk()->assertSee('Drivers waiting approval');
        $this->actingAs($admin)->get(route('admin.drivers.index'))->assertOk()->assertSee('Juma Hassan');
        $this->actingAs($admin)->get(route('admin.drivers.show', $driver))->assertOk()->assertSee('MC123ABC');
        $this->actingAs($admin)->get(route('admin.drivers.document', $driver->documents->first()))->assertOk();

        $this->actingAs($admin)->post(route('admin.drivers.approve', $driver))->assertRedirect();
        $this->assertSame('approved', $driver->fresh()->status);
        $this->assertStringContainsString('Umekubaliwa', end($this->sms->sent)['message']);

        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/v1/me')->assertOk()->assertJson(['driver' => ['status' => 'approved']]);
    }

    public function test_admin_sends_back_and_driver_fixes_and_resubmits(): void
    {
        $token = $this->driverToken();
        $this->completeApplication($token);
        $this->withToken($token)->postJson('/api/v1/driver/onboarding/submit')->assertOk();
        $driver = DriverProfile::first();

        $admin = User::create(['name' => 'Admin', 'email' => 'a@test.tz', 'role' => 'operations', 'password' => 'secret123']);
        $this->actingAs($admin)->post(route('admin.drivers.reject', $driver), [
            'reason' => 'Picha ya leseni haisomeki', 'notes' => ['licence' => 'Piga picha upya'],
        ])->assertRedirect();

        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/v1/driver/onboarding')->assertOk()->assertJson(['driver' => [
            'status' => 'rejected', 'rejection_reason' => 'Picha ya leseni haisomeki',
        ]]);

        $this->withToken($token)->post('/api/v1/driver/onboarding/documents', [
            'type' => 'licence', 'file' => UploadedFile::fake()->image('licence2.jpg'),
        ], ['Accept' => 'application/json'])->assertOk();
        $this->withToken($token)->postJson('/api/v1/driver/onboarding/submit')->assertOk()->assertJson(['driver' => ['status' => 'pending']]);
        $this->assertSame(5, $driver->documents()->count());
    }

    public function test_only_admins_reach_the_portal(): void
    {
        $rider = User::create(['name' => 'R', 'phone' => '255712000000', 'role' => 'rider']);
        $this->actingAs($rider)->get(route('admin.drivers.index'))->assertRedirect(route('login'));
        $this->app['auth']->forgetGuards();
        $this->get(route('admin.dashboard'))->assertRedirect(route('login'));
    }
}
