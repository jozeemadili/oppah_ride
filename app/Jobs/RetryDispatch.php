<?php

namespace App\Jobs;

use App\Models\Trip;
use App\Services\DispatchService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Nobody free nearby a moment ago: look again (drivers come online all the time). */
class RetryDispatch implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public function __construct(public int $tripId) {}

    public function handle(DispatchService $dispatch): void
    {
        if ($trip = Trip::find($this->tripId)) {
            $dispatch->next($trip);
        }
    }
}
