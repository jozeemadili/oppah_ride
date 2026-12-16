<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DriverProfile;
use App\Models\Trip;
use App\Models\RiderProfile;
use App\Models\VehicleCategory;

class DashboardController extends Controller
{
    public function __invoke()
    {
        $today = Trip::whereDate('created_at', today());

        return view('admin.dashboard', [
            'stats' => [
                'trips_today' => (clone $today)->count(),
                'completed_today' => (clone $today)->where('status', Trip::COMPLETED)->count(),
                'revenue_today' => (int) (clone $today)->where('status', Trip::COMPLETED)->sum('final_fare'),
                'commission_today' => (int) (clone $today)->where('status', Trip::COMPLETED)->sum('commission'),
                'owed' => -(int) DriverProfile::where('balance', '<', 0)->sum('balance'),
                'active_trips' => Trip::active()->count(),
                'drivers_online' => DriverProfile::where('is_online', true)->count(),
                'drivers_pending' => DriverProfile::where('status', 'pending')->count(),
                'riders' => RiderProfile::count(),
            ],
            'categories' => VehicleCategory::orderBy('sort')->get(),
            'recentTrips' => Trip::with(['rider', 'driver', 'category'])->latest()->limit(10)->get(),
        ]);
    }
}
