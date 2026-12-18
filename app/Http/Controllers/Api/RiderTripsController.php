<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Trip;
use App\Services\DispatchService;
use App\Services\TripPresenter;
use App\Services\TripService;
use Illuminate\Http\Request;

/** Rider side of a trip: request, follow, cancel, rate, history. */
class RiderTripsController extends Controller
{
    public function __construct(private TripService $trips) {}

    public function store(Request $request, DispatchService $dispatch)
    {
        // A trip still "searching" from before (e.g. the app timed out) is brought up to
        // date first, so a stale one ends as "no driver found" instead of blocking this one.
        $open = Trip::where('rider_id', $request->user()->id)->where('status', Trip::SEARCHING)->get();
        foreach ($open as $old) {
            $dispatch->tick($old);
        }

        $point = fn ($name) => [
            "{$name}.lat" => ['required', 'numeric', 'between:-90,90'],
            "{$name}.lng" => ['required', 'numeric', 'between:-180,180'],
            "{$name}.address" => ['required', 'string', 'max:250'],
        ];
        $data = $request->validate($point('pickup') + $point('dropoff') + [
            'stops' => ['nullable', 'array', 'max:'.TripService::MAX_STOPS],
            'stops.*.lat' => ['required', 'numeric', 'between:-90,90'],
            'stops.*.lng' => ['required', 'numeric', 'between:-180,180'],
            'stops.*.address' => ['required', 'string', 'max:250'],
            'vehicle_category_id' => ['required', 'integer'],
            'payment_method' => ['nullable', 'in:cash'], // mobile money arrives in Phase 4
        ]);

        $trip = $this->trips->request(
            $request->user(),
            ['lat' => (float) $data['pickup']['lat'], 'lng' => (float) $data['pickup']['lng'], 'address' => $data['pickup']['address']],
            ['lat' => (float) $data['dropoff']['lat'], 'lng' => (float) $data['dropoff']['lng'], 'address' => $data['dropoff']['address']],
            (int) $data['vehicle_category_id'],
            'cash',
            array_map(fn ($p) => ['lat' => (float) $p['lat'], 'lng' => (float) $p['lng'], 'address' => $p['address']], $data['stops'] ?? []),
        );

        return ['data' => TripPresenter::forRider($trip)];
    }

    /** The trip going on now (null if none). The app asks this on start and every few seconds as a fallback. */
    public function current(Request $request, DispatchService $dispatch)
    {
        $trip = Trip::where('rider_id', $request->user()->id)->active()->latest('id')->first();
        if ($trip) {
            $dispatch->tick($trip);
            $trip->refresh();
        }

        return ['data' => $trip ? TripPresenter::forRider($trip) : null];
    }

    public function show(Request $request, Trip $trip, DispatchService $dispatch)
    {
        $this->own($request, $trip);
        $dispatch->tick($trip);

        return ['data' => TripPresenter::forRider($trip->refresh())];
    }

    public function cancel(Request $request, Trip $trip)
    {
        $this->own($request, $trip);
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:250']]);

        return ['data' => TripPresenter::forRider($this->trips->cancel($trip, $request->user(), $data['reason'] ?? null))];
    }

    public function destination(Request $request, Trip $trip)
    {
        $this->own($request, $trip);
        $data = $request->validate([
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
            'address' => ['required', 'string', 'max:250'],
        ]);
        $trip = $this->trips->changeDestination($trip, $request->user(), ['lat' => (float) $data['lat'], 'lng' => (float) $data['lng'], 'address' => $data['address']]);

        return ['data' => TripPresenter::forRider($trip)];
    }

    /** What the rider paid, part by part. */
    public function receipt(Request $request, Trip $trip)
    {
        $this->own($request, $trip);
        abort_unless($trip->status === Trip::COMPLETED, 404);

        return ['data' => TripPresenter::receipt($trip)];
    }

    public function rate(Request $request, Trip $trip)
    {
        $this->own($request, $trip);
        $data = $request->validate([
            'stars' => ['required', 'integer', 'between:1,5'],
            'comment' => ['nullable', 'string', 'max:250'],
        ]);
        $this->trips->rate($trip, $request->user(), $data['stars'], $data['comment'] ?? null);

        return ['message' => 'Thank you! / Asante!'];
    }

    public function index(Request $request)
    {
        $trips = Trip::where('rider_id', $request->user()->id)
            ->whereIn('status', [Trip::COMPLETED, Trip::CANCELLED, Trip::NO_DRIVER_FOUND])
            ->with(['category', 'driver.driverProfile', 'vehicle', 'ratings'])
            ->latest('id')->paginate(20);

        return [
            'data' => $trips->getCollection()->map(fn (Trip $t) => TripPresenter::forRider($t)),
            'next_page' => $trips->hasMorePages() ? $trips->currentPage() + 1 : null,
        ];
    }

    /** Free cars near the pickup point, for the home map (positions rounded, no names). */
    public function nearby(Request $request)
    {
        $data = $request->validate(['lat' => ['required', 'numeric', 'between:-90,90'], 'lng' => ['required', 'numeric', 'between:-180,180']]);

        return ['data' => \App\Models\DriverProfile::query()
            ->where('status', 'approved')->where('is_online', true)
            ->where('balance', '>', -\App\Services\Ledger::debtLimit())
            ->where('last_seen_at', '>=', now()->subSeconds(config('ride.dispatch.location_fresh_seconds')))
            ->whereBetween('last_lat', [$data['lat'] - 0.05, $data['lat'] + 0.05])
            ->whereBetween('last_lng', [$data['lng'] - 0.05, $data['lng'] + 0.05])
            ->with('currentVehicle.category')
            ->limit(30)->get()
            ->map(fn ($d) => [
                'lat' => round((float) $d->last_lat, 4),
                'lng' => round((float) $d->last_lng, 4),
                'heading' => $d->last_heading !== null ? (float) $d->last_heading : null,
                'category' => $d->currentVehicle?->category?->code,
            ])];
    }

    private function own(Request $request, Trip $trip): void
    {
        abort_unless($trip->rider_id === $request->user()->id, 404);
    }
}
