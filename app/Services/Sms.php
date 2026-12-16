<?php

namespace App\Services;

use AfricasTalking\SDK\AfricasTalking;
use Illuminate\Support\Facades\Log;

/** Sends SMS through Africa's Talking; with SMS_DRIVER=log it only writes them to the log. */
class Sms
{
    public function send(string $phone, string $message): bool
    {
        if (config('ride.sms_driver') !== 'africastalking') {
            Log::info("SMS to {$phone}: {$message}");

            return true;
        }

        try {
            $at = new AfricasTalking(config('services.africastalking.username'), config('services.africastalking.key'));
            $at->sms()->send(array_filter([
                'to' => '+'.$phone,
                'message' => $message,
                'from' => config('services.africastalking.from'),
            ]));

            return true;
        } catch (\Throwable $e) {
            Log::warning('SMS send failed: '.$e->getMessage());

            return false;
        }
    }
}
