<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;

/**
 * Sends a broadcast event without ever failing the request: if the Reverb
 * server is down the apps still catch up by polling.
 */
class Realtime
{
    public static function send(object $event): void
    {
        try {
            broadcast($event);
        } catch (\Throwable $e) {
            Log::warning('Realtime send failed: '.$e->getMessage());
        }
    }
}
