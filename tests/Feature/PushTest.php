<?php

namespace Tests\Feature;

use App\Services\Push\Fcm;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PushTest extends TestCase
{
    private function fcm(): Fcm
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($key, $pem);
        $path = tempnam(sys_get_temp_dir(), 'fcm');
        file_put_contents($path, json_encode(['type' => 'service_account', 'project_id' => 'test-proj', 'private_key' => $pem, 'client_email' => 'x@test-proj.iam.gserviceaccount.com']));
        config(['services.fcm.credentials' => $path]);
        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'tok', 'expires_in' => 3600]),
            'fcm.googleapis.com/*' => Http::response(['name' => 'ok']),
        ]);

        return new Fcm;
    }

    public function test_a_trip_request_rings_on_the_offer_channel(): void
    {
        $this->assertSame(Fcm::SENT, $this->fcm()->send('device', 'New trip request', 'Pickup: Posta', ['type' => 'offer', 'offer_id' => 5]));

        Http::assertSent(function ($req) {
            if (! str_contains($req->url(), 'fcm.googleapis.com')) {
                return false;
            }
            $a = $req['message']['android'];

            return $a['priority'] === 'high' && $a['ttl'] === '15s'
                && $a['notification']['channel_id'] === 'oppah_trip_offers'
                && $a['notification']['tag'] === 'trip_offer'
                && $a['notification']['notification_priority'] === 'PRIORITY_MAX'
                && count($a['notification']['vibrate_timings']) === 6
                && $req['message']['data']['offer_id'] === '5';
        });
    }

    public function test_other_messages_keep_the_normal_channel(): void
    {
        $this->fcm()->send('device', 'Trip done', 'Thanks', ['type' => 'trip']);

        Http::assertSent(fn ($req) => str_contains($req->url(), 'fcm.googleapis.com')
            && $req['message']['android']['notification']['channel_id'] === 'oppah_ride_alerts'
            && ! isset($req['message']['android']['ttl'], $req['message']['android']['notification']['tag']));
    }
}
