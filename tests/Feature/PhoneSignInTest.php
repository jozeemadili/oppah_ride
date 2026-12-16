<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Sms;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\Support\FakeSms;
use Tests\TestCase;

class PhoneSignInTest extends TestCase
{
    use RefreshDatabase;

    private FakeSms $sms;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sms = new FakeSms();
        $this->app->instance(Sms::class, $this->sms);
    }

    private function signIn(string $app = 'rider', string $phone = '0712345678'): array
    {
        $this->postJson('/api/v1/auth/otp/request', ['phone' => $phone, 'app' => $app])
            ->assertOk()->assertJson(['phone' => '255712345678']);

        return $this->postJson('/api/v1/auth/otp/verify', [
            'phone' => $phone, 'code' => $this->sms->lastCode(), 'app' => $app,
        ])->assertOk()->json();
    }

    public function test_new_rider_signs_in_with_sms_code_and_sets_name(): void
    {
        $res = $this->signIn();

        $this->assertNotEmpty($res['token']);
        $this->assertTrue($res['needs_name']);
        $this->assertSame('rider', $res['app']);
        $this->assertDatabaseHas('rider_profiles', ['user_id' => $res['user']['id']]);

        $this->withToken($res['token'])->postJson('/api/v1/me', ['name' => 'Asha Juma'])
            ->assertOk()->assertJson(['needs_name' => false, 'user' => ['name' => 'Asha Juma']]);
    }

    public function test_fixed_test_code_signs_in_both_apps_without_sms(): void
    {
        config(['ride.otp.test_code' => '123456']);

        foreach (['rider' => '0712345678', 'driver' => '0754000111'] as $app => $phone) {
            // more requests than the hourly limit: nothing is paid for in test mode
            for ($i = 0; $i < 7; $i++) {
                $this->travel(61)->seconds();
                $this->postJson('/api/v1/auth/otp/request', ['phone' => $phone, 'app' => $app])->assertOk();
            }
            $this->postJson('/api/v1/auth/otp/verify', ['phone' => $phone, 'code' => '654321', 'app' => $app])->assertStatus(422);
            $this->postJson('/api/v1/auth/otp/verify', ['phone' => $phone, 'code' => '123456', 'app' => $app])
                ->assertOk()->assertJsonPath('app', $app);
        }
        $this->assertSame([], $this->sms->sent);
    }

    public function test_a_malformed_test_code_is_ignored(): void
    {
        config(['ride.otp.test_code' => '123']);
        $this->postJson('/api/v1/auth/otp/request', ['phone' => '0712345678', 'app' => 'rider'])->assertOk();
        $this->assertCount(1, $this->sms->sent);
    }

    public function test_wrong_code_is_refused_and_burnt_after_five_tries(): void
    {
        $this->postJson('/api/v1/auth/otp/request', ['phone' => '0712345678', 'app' => 'rider'])->assertOk();
        $good = $this->sms->lastCode();
        $bad = $good === '000000' ? '111111' : '000000';

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/auth/otp/verify', ['phone' => '0712345678', 'code' => $bad, 'app' => 'rider'])
                ->assertStatus(422)->assertJsonValidationErrors('code');
        }
        // Even the right code no longer works.
        $this->postJson('/api/v1/auth/otp/verify', ['phone' => '0712345678', 'code' => $good, 'app' => 'rider'])
            ->assertStatus(422);
    }

    public function test_codes_cannot_be_asked_for_too_often(): void
    {
        $this->postJson('/api/v1/auth/otp/request', ['phone' => '0712345678', 'app' => 'rider'])->assertOk();
        $this->postJson('/api/v1/auth/otp/request', ['phone' => '0712345678', 'app' => 'rider'])
            ->assertStatus(422)->assertJsonValidationErrors('phone');
    }

    public function test_invalid_number_is_refused(): void
    {
        $this->postJson('/api/v1/auth/otp/request', ['phone' => '0812345678', 'app' => 'rider'])
            ->assertStatus(422)->assertJsonValidationErrors('phone');
        $this->assertEmpty($this->sms->sent);
    }

    public function test_rider_token_cannot_use_driver_routes(): void
    {
        $res = $this->signIn('rider');
        $this->withToken($res['token'])->getJson('/api/v1/driver/onboarding')->assertForbidden();
    }

    public function test_blocked_user_cannot_sign_in(): void
    {
        User::create(['name' => 'X', 'phone' => '255712345678', 'role' => 'rider', 'status' => 'blocked']);
        $this->postJson('/api/v1/auth/otp/request', ['phone' => '0712345678', 'app' => 'rider'])
            ->assertStatus(422)->assertJsonValidationErrors('phone');
    }

    public function test_logout_ends_the_token(): void
    {
        $res = $this->signIn();
        $this->withToken($res['token'])->postJson('/api/v1/logout')->assertOk();
        $this->app['auth']->forgetGuards();
        $this->withToken($res['token'])->getJson('/api/v1/me')->assertUnauthorized();
    }

    public function test_codes_are_stored_hashed(): void
    {
        $this->postJson('/api/v1/auth/otp/request', ['phone' => '0712345678', 'app' => 'rider'])->assertOk();
        $row = \App\Models\OtpCode::first();
        $this->assertNotSame($this->sms->lastCode(), $row->code_hash);
        $this->assertTrue(Hash::check($this->sms->lastCode(), $row->code_hash));
    }
}
