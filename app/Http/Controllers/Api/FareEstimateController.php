<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Zone;
use App\Services\FareService;
use App\Services\Maps\Maps;
use App\Services\Maps\MapsException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/** Route and an upfront price for every vehicle type, before the rider requests. */
class FareEstimateController extends Controller
{
    public const MAX_STOPS = 2;

    public function __invoke(Request $request, Maps $maps, FareService $fares)
    {
        $point = fn ($name) => ["{$name}.lat" => ['required', 'numeric', 'between:-90,90'], "{$name}.lng" => ['required', 'numeric', 'between:-180,180']];
        $data = $request->validate($point('pickup') + $point('dropoff') + [
            'stops' => ['nullable', 'array', 'max:'.self::MAX_STOPS],
            'stops.*.lat' => ['required', 'numeric', 'between:-90,90'],
            'stops.*.lng' => ['required', 'numeric', 'between:-180,180'],
        ]);

        $pickup = [(float) $data['pickup']['lat'], (float) $data['pickup']['lng']];
        $dropoff = [(float) $data['dropoff']['lat'], (float) $data['dropoff']['lng']];
        $stops = array_map(fn ($s) => [(float) $s['lat'], (float) $s['lng']], $data['stops'] ?? []);

        $zone = Zone::at(...$pickup);
        if (! $zone) {
            throw ValidationException::withMessages(['pickup' => 'Oppah Ride is not available here yet. / Oppah Ride bado haijafika eneo hili.']);
        }
        if (! $zone->contains(...$dropoff)) {
            throw ValidationException::withMessages(['dropoff' => "Trips must end inside {$zone->name}. / Safari lazima iishie ndani ya {$zone->name}."]);
        }

        try {
            $route = $maps->route([$pickup, ...$stops, $dropoff]);
        } catch (MapsException $e) {
            Log::warning($e->getMessage());

            return response()->json(['message' => 'Could not find a route. Try again. / Imeshindikana kupata njia. Jaribu tena.'], 503);
        }

        if ($route['distance_m'] < 200) {
            throw ValidationException::withMessages(['dropoff' => 'Pickup and destination are too close. / Mahali pa kuchukuliwa na unakoenda ni karibu mno.']);
        }

        return [
            'zone' => ['id' => $zone->id, 'name' => $zone->name],
            'route' => $route,
            'options' => $fares->options($zone, $route['distance_m'], $route['duration_s']),
            'currency' => 'TZS',
            // an old cancellation fee, added to the next trip's cash
            'owed_fees' => max(0, -(int) ($request->user()->riderProfile?->balance ?? 0)),
        ];
    }
}
