<?php

namespace App\Jobs;

use App\Services\DispatchService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Runs just after an offer's time is up: if the driver did not answer, try the next one. */
class ExpireTripOffer implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public function __construct(public int $offerId) {}

    public function handle(DispatchService $dispatch): void
    {
        $dispatch->expire($this->offerId);
    }
}
