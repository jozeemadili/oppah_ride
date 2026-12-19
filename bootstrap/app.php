<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    // Apps sign private channels with their Sanctum token: POST /api/broadcasting/auth
    ->withBroadcasting(__DIR__.'/../routes/channels.php', ['prefix' => 'api', 'middleware' => ['api', 'auth:sanctum', 'app.user']])
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'admin' => \App\Http\Middleware\EnsureAdmin::class,
            'admin.role' => \App\Http\Middleware\EnsureAdminRole::class,
            'app.user' => \App\Http\Middleware\EnsureAppUser::class,
            'abilities' => \Laravel\Sanctum\Http\Middleware\CheckAbilities::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // A rate limit was hit: a plain message in both languages (the apps show one).
        $exceptions->render(function (\Illuminate\Http\Exceptions\ThrottleRequestsException $e, $request) {
            if (! $request->expectsJson()) {
                return null;
            }
            $wait = max(1, (int) ($e->getHeaders()['Retry-After'] ?? 60));

            return response()->json([
                'message' => "Too many tries. Please wait {$wait} seconds and try again. / Umejaribu mara nyingi. Tafadhali subiri sekunde {$wait} kisha ujaribu tena.",
                'retry_after' => $wait,
            ], 429, $e->getHeaders());
        });
    })->create();
