<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DriverProfile;
use App\Models\Trip;
use App\Services\TripService;
use Illuminate\Http\Request;

/** Trips: live board and map, the list with search, one trip's full story. */
class TripsController extends Controller
{
    public const TABS = [
        'live' => ['Live now', Trip::ACTIVE],
        'completed' => ['Completed', [Trip::COMPLETED]],
        'cancelled' => ['Cancelled', [Trip::CANCELLED]],
        'no_driver' => ['No driver found', [Trip::NO_DRIVER_FOUND]],
    ];

    public function index(Request $request)
    {
        $tab = array_key_exists($request->query('tab'), self::TABS) ? $request->query('tab') : 'live';
        $search = trim((string) $request->query('q'));
        $phone = \App\Services\Phone::searchable($search);

        $trips = Trip::with(['rider', 'driver', 'category', 'vehicle'])
            ->whereIn('status', self::TABS[$tab][1])
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('code', 'like', "%{$search}%")
                ->orWhereHas('rider', fn ($u) => $u->where('phone', 'like', "%{$phone}%")->orWhere('name', 'like', "%{$search}%"))
                ->orWhereHas('driver', fn ($u) => $u->where('phone', 'like', "%{$phone}%")->orWhere('name', 'like', "%{$search}%"))))
            ->latest('id')->paginate(25)->withQueryString();

        $counts = collect(self::TABS)->map(fn ($t) => Trip::whereIn('status', $t[1])->count());

        return view('admin.trips.index', compact('trips', 'tab', 'counts', 'search'));
    }

    public function show(Trip $trip)
    {
        $trip->load(['rider.riderProfile', 'driver.driverProfile', 'vehicle', 'category', 'zone', 'offers.driver', 'ratings', 'stops', 'messages']);

        return view('admin.trips.show', [
            'trip' => $trip,
            'stopPoints' => $trip->stops->map(fn ($s) => [(float) $s->lat, (float) $s->lng])->values(),
            'trail' => $trip->locations()->orderBy('recorded_at')->get(['lat', 'lng'])
                ->map(fn ($p) => [(float) $p->lat, (float) $p->lng]),
        ]);
    }

    public function receipt(Trip $trip)
    {
        abort_unless($trip->status === Trip::COMPLETED, 404);

        return \Barryvdh\DomPDF\Facade\Pdf::loadView('pdf.receipt', ['r' => \App\Services\TripPresenter::receipt($trip)])
            ->setPaper('a5')->download("risiti-{$trip->code}.pdf");
    }

    public function cancel(Request $request, Trip $trip, TripService $trips)
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:250']]);
        $trips->cancelByAdmin($trip, $data['reason']);

        return back()->with('success', "Trip {$trip->code} cancelled. Rider and driver were told.");
    }

    public function map()
    {
        return view('admin.trips.map');
    }

    /** Positions for the live map, refreshed every few seconds. */
    public function mapData()
    {
        $fresh = now()->subSeconds(config('ride.dispatch.location_fresh_seconds'));
        $busy = Trip::active()->whereNotNull('driver_id')->pluck('status', 'driver_id');

        return [
            'drivers' => DriverProfile::with(['user:id,name,phone', 'currentVehicle.category'])
                ->where('is_online', true)->where('last_seen_at', '>=', $fresh)->whereNotNull('last_lat')->get()
                ->map(fn ($d) => [
                    'lat' => (float) $d->last_lat, 'lng' => (float) $d->last_lng,
                    'name' => $d->user->name, 'type' => $d->currentVehicle?->category?->name,
                    'plate' => $d->currentVehicle?->plate_no,
                    'status' => $busy[$d->user_id] ?? 'free',
                ]),
            'waiting' => Trip::where('status', Trip::SEARCHING)->get()->map(fn ($t) => [
                'lat' => (float) $t->pickup_lat, 'lng' => (float) $t->pickup_lng, 'code' => $t->code,
                'url' => route('admin.trips.show', $t), 'since' => $t->created_at->diffForHumans(),
            ]),
            'time' => now()->format('H:i:s'),
        ];
    }
}
