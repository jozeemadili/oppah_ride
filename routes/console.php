<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Shared hosting has no queue worker: every minute, move trips that are looking for a
// driver along (expire unanswered offers, offer the next driver, give up after 2 minutes).
// Cron: * * * * * cd ~/oppah_ride && php artisan schedule:run
Artisan::command('trips:tick', function (App\Services\DispatchService $dispatch) {
    $n = 0;
    App\Models\Trip::where('status', App\Models\Trip::SEARCHING)->each(function ($trip) use ($dispatch, &$n) {
        $dispatch->tick($trip);
        $n++;
    });
    $this->info("Checked {$n} searching trips.");
})->purpose('Move searching trips along without a queue worker');

Illuminate\Support\Facades\Schedule::command('trips:tick')->everyMinute()->withoutOverlapping();
