<?php

use App\Http\Controllers\Admin\AuthController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\DriversController;
use App\Http\Controllers\Admin\FinanceController;
use App\Http\Controllers\Admin\PlacesController;
use App\Http\Controllers\Admin\PricingController;
use App\Http\Controllers\Admin\ReportsController;
use App\Http\Controllers\Admin\TripsController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect()->route('login'));

Route::get('/login', [AuthController::class, 'show'])->name('login');
Route::post('/login', [AuthController::class, 'login'])->name('login.submit')->middleware('throttle:10,1');
Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

Route::prefix('admin')->name('admin.')->middleware(['auth', 'admin'])->group(function () {
    Route::get('/', DashboardController::class)->name('dashboard');

    Route::controller(DriversController::class)->prefix('drivers')->name('drivers.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('{driver}', 'show')->name('show');
        Route::post('{driver}/approve', 'approve')->name('approve')->middleware('admin.role:super_admin,operations');
        Route::post('{driver}/reject', 'reject')->name('reject')->middleware('admin.role:super_admin,operations');
        Route::post('{driver}/suspend', 'suspend')->name('suspend')->middleware('admin.role:super_admin,operations');
        Route::post('{driver}/reinstate', 'reinstate')->name('reinstate')->middleware('admin.role:super_admin,operations');
        Route::get('documents/{document}', 'document')->name('document');
    });

    Route::controller(TripsController::class)->prefix('trips')->name('trips.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('map', 'map')->name('map');
        Route::get('map/data', 'mapData')->name('map.data');
        Route::get('{trip}', 'show')->name('show')->whereNumber('trip');
        Route::get('{trip}/receipt', 'receipt')->name('receipt')->whereNumber('trip');
        Route::post('{trip}/cancel', 'cancel')->name('cancel')->whereNumber('trip')->middleware('admin.role:super_admin,operations,support');
    });

    Route::middleware('admin.role:super_admin,finance')->group(function () {
        Route::controller(FinanceController::class)->prefix('finance')->name('finance.')->group(function () {
            Route::get('balances', 'balances')->name('balances');
            Route::get('balances/{driver}', 'driver')->name('driver');
            Route::post('balances/{driver}/payment', 'payment')->name('payment');
            Route::post('balances/{driver}/payout', 'payout')->name('payout');
            Route::post('balances/{driver}/adjustment', 'adjustment')->name('adjustment')->middleware('admin.role:super_admin');
            Route::get('payments', 'payments')->name('payments');
        });
        Route::controller(ReportsController::class)->prefix('reports')->name('reports.')->group(function () {
            Route::get('revenue', 'revenue')->name('revenue');
            Route::get('drivers', 'drivers')->name('drivers');
        });
    });

    Route::controller(PlacesController::class)->middleware('admin.role:super_admin,operations')->prefix('places')->name('places.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('new', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::post('import', 'import')->name('import');
        Route::get('suggestions', 'suggestions')->name('suggestions');
        Route::post('suggestions/{suggestion}/reject', 'reject')->name('suggestions.reject');
        Route::get('{place}/edit', 'edit')->name('edit');
        Route::post('{place}', 'update')->name('update');
        Route::delete('{place}', 'destroy')->name('destroy');
    });

    Route::controller(PricingController::class)->middleware('admin.role:super_admin,operations')->prefix('pricing')->name('pricing.')->group(function () {
        Route::get('vehicle-types', 'categories')->name('categories');
        Route::post('vehicle-types/{category}', 'updateCategory')->name('categories.update');
        Route::get('cities', 'zones')->name('zones');
        Route::post('cities', 'storeZone')->name('zones.store');
        Route::get('cities/{zone}', 'zone')->name('zone');
        Route::post('cities/{zone}', 'updateZone')->name('zone.update');
        Route::post('cities/{zone}/fares', 'updateFares')->name('fares.update');
        Route::post('cities/{zone}/surge', 'storeSurge')->name('surge.store');
        Route::post('surge/{surge}/end', 'endSurge')->name('surge.end');
    });
});
