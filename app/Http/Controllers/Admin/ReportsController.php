<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Trip;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Money reports for a date range, on screen and as Excel (CSV). */
class ReportsController extends Controller
{
    public function revenue(Request $request)
    {
        [$from, $to] = FinanceController::range($request);
        $done = fn () => Trip::where('status', Trip::COMPLETED)->whereBetween('completed_at', [$from, $to]);
        $day = DB::connection()->getDriverName() === 'sqlite' ? 'date(completed_at)' : 'DATE(completed_at)';

        $days = $done()->selectRaw("{$day} as day, count(*) as trips, sum(final_fare) as fares, sum(commission) as commission, sum(previous_fees) as fees")
            ->groupBy('day')->orderBy('day')->get();

        if ($request->query('export') === 'csv') {
            return FinanceController::csv("revenue-{$from->toDateString()}-{$to->toDateString()}.csv",
                ['Date', 'Trips', 'Fares (TZS)', 'Commission (TZS)', 'Driver earnings (TZS)'],
                $days->map(fn ($d) => [$d->day, $d->trips, (int) $d->fares, (int) $d->commission, (int) $d->fares - (int) $d->commission]));
        }

        $cancelled = Trip::whereIn('status', [Trip::CANCELLED, Trip::NO_DRIVER_FOUND])->whereBetween('created_at', [$from, $to]);

        return view('admin.reports.revenue', [
            'from' => $from, 'to' => $to, 'days' => $days,
            'totals' => [
                'trips' => (int) $days->sum('trips'),
                'fares' => (int) $days->sum('fares'),
                'commission' => (int) $days->sum('commission'),
                'cancelled' => (clone $cancelled)->where('status', Trip::CANCELLED)->count(),
                'no_driver' => (clone $cancelled)->where('status', Trip::NO_DRIVER_FOUND)->count(),
                'cancel_fees' => (int) (clone $cancelled)->sum('cancellation_fee'),
            ],
            'byType' => $done()->join('vehicle_categories', 'vehicle_categories.id', '=', 'trips.vehicle_category_id')
                ->selectRaw('vehicle_categories.name, count(*) as trips, sum(final_fare) as fares, sum(commission) as commission')
                ->groupBy('vehicle_categories.name')->orderByDesc('fares')->get(),
            'byCity' => $done()->join('zones', 'zones.id', '=', 'trips.zone_id')
                ->selectRaw('zones.name, count(*) as trips, sum(final_fare) as fares, sum(commission) as commission')
                ->groupBy('zones.name')->orderByDesc('fares')->get(),
        ]);
    }

    public function drivers(Request $request)
    {
        [$from, $to] = FinanceController::range($request);
        $rows = Trip::where('trips.status', Trip::COMPLETED)->whereBetween('completed_at', [$from, $to])
            ->join('users', 'users.id', '=', 'trips.driver_id')
            ->join('driver_profiles', 'driver_profiles.user_id', '=', 'users.id')
            ->selectRaw('driver_profiles.id as profile_id, users.name, users.phone, driver_profiles.balance, count(*) as trips,
                sum(final_fare) as fares, sum(commission) as commission, avg(driver_profiles.rating) as rating')
            ->groupBy('driver_profiles.id', 'users.name', 'users.phone', 'driver_profiles.balance')
            ->orderByDesc('fares')->get();

        if ($request->query('export') === 'csv') {
            return FinanceController::csv("driver-earnings-{$from->toDateString()}-{$to->toDateString()}.csv",
                ['Driver', 'Phone', 'Trips', 'Fares (TZS)', 'Commission (TZS)', 'Earnings (TZS)', 'Balance now (TZS)'],
                $rows->map(fn ($r) => [$r->name, $r->phone, $r->trips, (int) $r->fares, (int) $r->commission, (int) $r->fares - (int) $r->commission, (int) $r->balance]));
        }

        return view('admin.reports.drivers', compact('from', 'to', 'rows'));
    }
}
