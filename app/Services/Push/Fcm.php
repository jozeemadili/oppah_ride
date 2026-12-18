<?php

namespace App\Services\Push;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Firebase Cloud Messaging (HTTP v1). Signs a short JWT with the service
 * account key (config services.fcm.credentials), swaps it for an access token
 * (cached ~50 min) and sends one message per phone.
 */
class Fcm
{
    const SCOPE = 'https://www.googleapis.com/auth/firebase.messaging';
    const ANDROID_CHANNEL = 'oppah_ride_alerts'; // same id as the app's lib/core/push.dart
    const OFFER_CHANNEL = 'oppah_trip_offers';   // driver app: rings and vibrates (Push.offerChannelId)
    const OFFER_TAG = 'trip_offer';              // the app's own ring replaces this one

    // send() answers
    const SENT = 'sent';
    const GONE = 'gone';     // the token is dead: remove the device
    const FAILED = 'failed';

    protected $account;

    public function __construct()
    {
        $path = config('services.fcm.credentials');
        if ($path && is_readable($path)) {
            $json = json_decode((string) file_get_contents($path), true);
            if (!empty($json['private_key']) && !empty($json['client_email']) && !empty($json['project_id'])) {
                $this->account = $json;
            }
        }
    }

    public function enabled()
    {
        return (bool) $this->account;
    }

    /**
     * @param array $data string values only (FCM rule)
     * @param string|null $image public https link to a picture shown in the
     *                           message (the phone downloads it)
     */
    public function send($token, $title, $body, array $data = [], $image = null)
    {
        if (!$this->enabled()) {
            return self::FAILED;
        }

        $offer = ($data['type'] ?? null) === 'offer';
        $android = array_filter([
            'channel_id' => $offer ? self::OFFER_CHANNEL : self::ANDROID_CHANNEL,
            'sound' => 'default',
            'default_vibrate_timings' => $offer ? null : true,
            'vibrate_timings' => $offer ? ['0s', '0.9s', '0.4s', '0.9s', '0.4s', '0.9s'] : null,
            'notification_priority' => $offer ? 'PRIORITY_MAX' : 'PRIORITY_HIGH',
            'visibility' => 'PUBLIC',
            'tag' => $offer ? self::OFFER_TAG : null,
        ], fn ($v) => $v !== null);

        try {
            $res = Http::withToken($this->accessToken())
                ->timeout(10)
                ->post("https://fcm.googleapis.com/v1/projects/{$this->account['project_id']}/messages:send", [
                    'message' => [
                        'token' => $token,
                        'notification' => array_filter(['title' => $title, 'body' => $body, 'image' => $image]),
                        'data' => array_map('strval', $data),
                        // "Oppah Ride" alerts is a high-importance channel made by the
                        // app, so the message pops over the screen (like WhatsApp).
                        // Older app versions without it fall back to the default.
                        'android' => array_filter([
                            'priority' => 'high',
                            // a request is only worth showing while it can still be accepted
                            'ttl' => $offer ? config('ride.dispatch.offer_seconds').'s' : null,
                            'notification' => $android,
                        ]),
                    ],
                ]);
        } catch (\Throwable $e) {
            Log::warning('FCM send error: '.$e->getMessage());

            return self::FAILED;
        }

        if ($res->successful()) {
            return self::SENT;
        }

        $code = $res->json('error.details.0.errorCode') ?? $res->json('error.status');
        if ($res->status() === 404 || in_array($code, ['UNREGISTERED', 'INVALID_ARGUMENT'], true)) {
            return self::GONE;
        }
        if ($res->status() === 401) {
            Cache::forget($this->cacheKey());
        }
        Log::warning('FCM send failed', ['status' => $res->status(), 'code' => $code]);

        return self::FAILED;
    }

    protected function accessToken()
    {
        return Cache::remember($this->cacheKey(), now()->addMinutes(50), function () {
            $now = time();
            $jwt = $this->jwt([
                'iss' => $this->account['client_email'],
                'scope' => self::SCOPE,
                'aud' => 'https://oauth2.googleapis.com/token',
                'iat' => $now,
                'exp' => $now + 3600,
            ]);

            $res = Http::asForm()->timeout(10)->post('https://oauth2.googleapis.com/token', [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $jwt,
            ]);
            if (!$res->successful() || !$res->json('access_token')) {
                throw new \RuntimeException('FCM token request failed: HTTP '.$res->status());
            }

            return $res->json('access_token');
        });
    }

    protected function jwt(array $claims)
    {
        $b64 = fn ($v) => rtrim(strtr(base64_encode($v), '+/', '-_'), '=');
        $input = $b64(json_encode(['alg' => 'RS256', 'typ' => 'JWT'])).'.'.$b64(json_encode($claims));
        if (!openssl_sign($input, $signature, $this->account['private_key'], OPENSSL_ALGO_SHA256)) {
            throw new \RuntimeException('FCM: could not sign with the service account key.');
        }

        return $input.'.'.$b64($signature);
    }

    protected function cacheKey()
    {
        return 'fcm_access_token_'.md5($this->account['client_email']);
    }
}
