<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\DevicesController;
use App\Http\Controllers\Api\DriverOnboardingController;
use App\Http\Controllers\Api\DriverTripsController;
use App\Http\Controllers\Api\FareEstimateController;
use App\Http\Controllers\Api\PlacesController;
use App\Http\Controllers\Api\RiderTripsController;
use App\Http\Controllers\Api\TripMessagesController;
use App\Models\VehicleCategory;
use Illuminate\Support\Facades\Route;

// Oppah Ride apps (mobile/oppah_ride_app). Messages are "English / Kiswahili"; the app shows the user's half.
Route::prefix('v1')->group(function () {
    Route::get('ping', fn () => ['ok' => true, 'app' => config('app.name'), 'time' => now()->toIso8601String()]);

    Route::get('vehicle-categories', fn () => [
        'data' => VehicleCategory::where('active', true)->orderBy('sort')
            ->get(['id', 'code', 'name', 'description', 'seats']),
    ]);

    // Phone + SMS code sign-in (both apps)
    Route::post('auth/otp/request', [AuthController::class, 'requestOtp'])->middleware('throttle:6,1,auth-otp-request');
    Route::post('auth/otp/verify', [AuthController::class, 'verifyOtp'])->middleware('throttle:10,1,auth-otp-verify');

    Route::middleware(['auth:sanctum', 'app.user'])->group(function () {
        Route::get('me', [AuthController::class, 'me']);
        Route::post('me', [AuthController::class, 'updateProfile']);
        Route::post('logout', [AuthController::class, 'logout']);
        Route::post('devices', [DevicesController::class, 'register']);
        Route::post('devices/remove', [DevicesController::class, 'unregister']);

        // Where the app opens its WebSocket (Reverb, Pusher protocol); channels are signed at POST /api/broadcasting/auth
        Route::get('realtime', fn () => [
            'key' => config('reverb.apps.apps.0.key'),
            'host' => config('ride.realtime.host') ?: request()->getHost(),
            'port' => config('ride.realtime.port'),
            'scheme' => config('ride.realtime.scheme'),
            'auth_path' => '/api/broadcasting/auth',
        ]);

        // Maps (both apps); search is per keystroke, so a higher limit
        Route::get('places/search', [PlacesController::class, 'search'])->middleware('throttle:60,1,places-search');
        Route::get('places/reverse', [PlacesController::class, 'reverse'])->middleware('throttle:30,1,places-reverse');
        Route::get('places/popular', [PlacesController::class, 'popular'])->middleware('throttle:30,1,places-popular');
        Route::post('places/suggest', [\App\Http\Controllers\Api\PlaceSuggestionsController::class, 'store'])->middleware('throttle:6,1,places-suggest');
        Route::get('places/suggestions', [\App\Http\Controllers\Api\PlaceSuggestionsController::class, 'mine']);

        // Rider app only
        Route::prefix('rider')->middleware('abilities:rider')->group(function () {
            Route::get('places', [PlacesController::class, 'saved']);
            Route::post('places', [PlacesController::class, 'save']);
            Route::delete('places/{id}', [PlacesController::class, 'delete'])->whereNumber('id');
            Route::post('fare-estimate', FareEstimateController::class)->middleware('throttle:30,1,fare-estimate');

            Route::get('drivers-nearby', [RiderTripsController::class, 'nearby'])->middleware('throttle:30,1,drivers-nearby');
            Route::get('trips', [RiderTripsController::class, 'index']);
            Route::post('trips', [RiderTripsController::class, 'store'])->middleware('throttle:10,1,trips');
            Route::get('trips/current', [RiderTripsController::class, 'current']);
            Route::get('trips/{trip}', [RiderTripsController::class, 'show'])->whereNumber('trip');
            Route::post('trips/{trip}/cancel', [RiderTripsController::class, 'cancel'])->whereNumber('trip');
            Route::post('trips/{trip}/rate', [RiderTripsController::class, 'rate'])->whereNumber('trip');
            Route::post('trips/{trip}/destination', [RiderTripsController::class, 'destination'])->whereNumber('trip')->middleware('throttle:10,1,trips-destination');
            Route::get('trips/{trip}/receipt', [RiderTripsController::class, 'receipt'])->whereNumber('trip');
        });

        // Chat during a trip (both apps)
        Route::get('trips/{trip}/messages', [TripMessagesController::class, 'index'])->whereNumber('trip');
        Route::post('trips/{trip}/messages', [TripMessagesController::class, 'store'])->whereNumber('trip')->middleware('throttle:30,1,trips-messages');

        // Driver app only
        Route::prefix('driver')->middleware('abilities:driver')->controller(DriverOnboardingController::class)->group(function () {
            Route::get('onboarding', 'show');
            Route::post('onboarding/details', 'details');
            Route::post('onboarding/vehicle', 'vehicle');
            Route::post('onboarding/documents', 'document')->middleware('throttle:30,1,driver-onboarding-documents');
            Route::post('onboarding/submit', 'submit');
        });

        Route::prefix('driver')->middleware('abilities:driver')->controller(DriverTripsController::class)->group(function () {
            Route::get('state', 'state');
            Route::post('online', 'online');
            Route::post('location', 'location')->middleware('throttle:120,1,driver-location');
            Route::post('offers/{offer}/accept', 'accept')->whereNumber('offer');
            Route::post('offers/{offer}/decline', 'decline')->whereNumber('offer');
            Route::get('trips/{trip}', 'show')->whereNumber('trip');
            Route::post('trips/{trip}/arrived', 'arrived')->whereNumber('trip');
            Route::post('trips/{trip}/start', 'start')->whereNumber('trip');
            Route::post('trips/{trip}/stops/{stop}/reached', 'reachStop')->whereNumber(['trip', 'stop']);
            Route::post('trips/{trip}/complete', 'complete')->whereNumber('trip');
            Route::post('trips/{trip}/cancel', 'cancel')->whereNumber('trip');
            Route::post('trips/{trip}/rate', 'rate')->whereNumber('trip');
            Route::get('trips', 'index');
            Route::get('earnings', 'earnings');
        });
    });
});
