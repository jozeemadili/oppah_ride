<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Place;
use App\Models\SavedPlace;
use App\Models\Zone;
use App\Services\Geo;
use App\Services\Maps\Maps;
use App\Services\Maps\MapsException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/** Place search, "where am I" and the rider's saved places (Home, Work...). */
class PlacesController extends Controller
{
    public function __construct(private Maps $maps) {}

    public function search(Request $request)
    {
        $data = $request->validate([
            'q' => ['required', 'string', 'min:2', 'max:100'],
            'lat' => ['nullable', 'numeric', 'between:-90,90'],
            'lng' => ['nullable', 'numeric', 'between:-180,180'],
        ]);

        $lat = isset($data['lat']) ? (float) $data['lat'] : null;
        $lng = isset($data['lng']) ? (float) $data['lng'] : null;
        $locale = $request->user()?->locale;

        // Oppah's own places first: they know local names the public map does not.
        $ours = Place::search($data['q'], $lat, $lng)->map(fn (Place $p) => $p->toResult($locale));
        try {
            $map = collect($this->maps->search($data['q'], $lat, $lng));
        } catch (MapsException $e) {
            Log::warning($e->getMessage());
            if ($ours->isEmpty()) {
                return response()->json(['message' => 'Search is not available now. Try again. / Utafutaji haupatikani sasa. Jaribu tena.'], 503);
            }
            $map = collect();
        }
        // Drop map results that are the same spot as one of ours.
        $map = $map->reject(fn ($m) => $ours->contains(fn ($o) => Geo::distance($o['lat'], $o['lng'], $m['lat'], $m['lng']) < 80))
            ->map(fn ($m) => $m + ['source' => 'map']);

        return ['data' => $ours->concat($map)->take(10)->values()];
    }

    public function reverse(Request $request)
    {
        $data = $request->validate([
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
        ]);

        // A pin dropped on (or next to) one of our places gets its name.
        $ours = Place::near((float) $data['lat'], (float) $data['lng'], 60)->first();
        if ($ours) {
            return ['data' => ['lat' => (float) $data['lat'], 'lng' => (float) $data['lng']] + $ours->toResult($request->user()?->locale)];
        }
        try {
            $place = $this->maps->reverse((float) $data['lat'], (float) $data['lng']);
        } catch (MapsException $e) {
            Log::warning($e->getMessage());
            $place = null;
        }

        // Without an address the pin still works: show the coordinates.
        return ['data' => $place ?? [
            'name' => 'Mahali palipochaguliwa',
            'address' => round($data['lat'], 5).', '.round($data['lng'], 5),
            'lat' => (float) $data['lat'],
            'lng' => (float) $data['lng'],
        ]];
    }

    /** Popular places in the rider's city, shown before anything is typed. */
    public function popular(Request $request)
    {
        $data = $request->validate([
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
        ]);
        $zone = Zone::at((float) $data['lat'], (float) $data['lng']);
        if (! $zone) {
            return ['data' => []];
        }
        $locale = $request->user()?->locale;

        return ['data' => Place::active()->with('zone')->where('zone_id', $zone->id)
            ->orderByDesc('uses')->orderBy('name')->limit(12)->get()
            ->map(fn (Place $p) => $p->toResult($locale))];
    }

    public function saved(Request $request)
    {
        return ['data' => $request->user()->savedPlaces()->orderBy('id')->get(['id', 'label', 'address', 'lat', 'lng'])];
    }

    /** Save a place; a label used before (e.g. "Home") is replaced. */
    public function save(Request $request)
    {
        $data = $request->validate([
            'label' => ['required', 'string', 'max:40'],
            'address' => ['required', 'string', 'max:255'],
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
        ]);
        $user = $request->user();
        if ($user->savedPlaces()->count() >= 20 && ! $user->savedPlaces()->where('label', $data['label'])->exists()) {
            return response()->json(['message' => 'You can save up to 20 places. / Unaweza kuhifadhi maeneo 20 tu.'], 422);
        }
        $place = SavedPlace::updateOrCreate(['user_id' => $user->id, 'label' => $data['label']], $data);

        return ['data' => $place->only(['id', 'label', 'address', 'lat', 'lng'])];
    }

    public function delete(Request $request, int $id)
    {
        $request->user()->savedPlaces()->whereKey($id)->delete();

        return ['ok' => true];
    }
}
