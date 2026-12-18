<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Place;
use App\Models\PlaceSuggestion;
use App\Models\Zone;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Oppah's own named places: added on a map or from a spreadsheet. */
class PlacesController extends Controller
{
    public function index(Request $request)
    {
        $zones = Zone::orderBy('name')->get();
        $zoneId = $request->integer('zone') ?: null;
        $search = trim((string) $request->query('q'));
        $category = array_key_exists($request->query('category'), Place::CATEGORIES) ? $request->query('category') : null;

        $query = Place::query()->with('zone')
            ->when($zoneId, fn ($q) => $q->where('zone_id', $zoneId))
            ->when($category, fn ($q) => $q->where('category', $category))
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q->where('name', 'like', "%{$search}%")->orWhere('aliases', 'like', "%{$search}%")));

        if ($request->query('export') === 'csv') {
            return FinanceController::csv('oppah-places.csv', ['name', 'lat', 'lng', 'category', 'aliases', 'description', 'city', 'active', 'trips'],
                $query->orderBy('name')->get()->map(fn (Place $p) => [$p->name, $p->lat, $p->lng, $p->category, $p->aliases, $p->description, $p->zone?->name, $p->active ? 1 : 0, $p->uses]));
        }

        $zone = $zones->firstWhere('id', $zoneId) ?? $zones->first();

        return view('admin.places.index', [
            'places' => (clone $query)->orderByDesc('uses')->orderBy('name')->paginate(50)->withQueryString(),
            'pins' => (clone $query)->limit(1000)->get(['id', 'name', 'lat', 'lng', 'active']),
            'zones' => $zones, 'zoneId' => $zoneId, 'search' => $search, 'category' => $category, 'suggested' => PlaceSuggestion::where('status', 'pending')->count(),
            'centre' => $zone ? [(float) $zone->center_lat, (float) $zone->center_lng] : [-6.7924, 39.2083],
        ]);
    }

    public function create(Request $request)
    {
        $place = new Place(['category' => 'other', 'active' => true]);
        $zone = Zone::find($request->integer('zone')) ?? Zone::orderBy('name')->first();
        if ($request->filled(['lat', 'lng'])) {
            $place->lat = (float) $request->query('lat');
            $place->lng = (float) $request->query('lng');
        }
        // Approving a suggestion from the apps: start from what was sent.
        $suggestion = PlaceSuggestion::where('status', 'pending')->find($request->integer('suggestion'));
        if ($suggestion) {
            $place->fill(['name' => $suggestion->name, 'category' => $suggestion->category, 'description' => $suggestion->note, 'lat' => $suggestion->lat, 'lng' => $suggestion->lng]);
        }

        return $this->form($place, $zone, $suggestion);
    }

    public function edit(Place $place)
    {
        return $this->form($place, $place->zone);
    }

    private function form(Place $place, ?Zone $zone, ?PlaceSuggestion $suggestion = null)
    {
        return view('admin.places.form', [
            'place' => $place,
            'suggestion' => $suggestion,
            'centre' => $place->lat ? [$place->lat, $place->lng] : ($zone ? [(float) $zone->center_lat, (float) $zone->center_lng] : [-6.7924, 39.2083]),
            'others' => Place::active()->whereKeyNot($place->id ?? 0)->get(['name', 'lat', 'lng']),
        ]);
    }

    public function store(Request $request)
    {
        $place = Place::create($this->data($request) + ['created_by' => $request->user()->id]);
        $suggestion = PlaceSuggestion::where('status', 'pending')->find($request->integer('suggestion_id'));
        if ($suggestion) {
            $suggestion->update(['status' => 'approved', 'place_id' => $place->id, 'reviewed_by' => $request->user()->id, 'reviewed_at' => now()]);

            return redirect()->route('admin.places.suggestions')->with('success', "{$place->name} added from {$suggestion->user?->name}'s suggestion.");
        }

        return redirect()->route('admin.places.index', ['zone' => $place->zone_id])->with('success', "{$place->name} added.".($place->zone_id ? '' : ' It is outside every city, so riders will not be able to start trips there yet.'));
    }

    public function update(Request $request, Place $place)
    {
        $place->update($this->data($request));

        return redirect()->route('admin.places.index', ['zone' => $place->zone_id])->with('success', "{$place->name} saved.");
    }

    public function destroy(Place $place)
    {
        $place->delete();

        return redirect()->route('admin.places.index', ['zone' => $place->zone_id])->with('success', "{$place->name} deleted.");
    }

    /** Places sent from the apps by riders and drivers, waiting to be checked. */
    public function suggestions(Request $request)
    {
        $status = in_array($request->query('status'), ['approved', 'rejected'], true) ? $request->query('status') : 'pending';
        $items = PlaceSuggestion::with(['user', 'zone', 'place', 'reviewer'])->where('status', $status)->latest('id')->paginate(30)->withQueryString();
        // Possible duplicates: our places already near each one.
        $near = $items->getCollection()->mapWithKeys(fn ($s) => [$s->id => Place::near($s->lat, $s->lng, 150)->take(2)]);

        return view('admin.places.suggestions', [
            'items' => $items, 'status' => $status, 'near' => $near,
            'pending' => PlaceSuggestion::where('status', 'pending')->count(),
        ]);
    }

    public function reject(Request $request, PlaceSuggestion $suggestion)
    {
        $data = $request->validate(['review_note' => ['nullable', 'string', 'max:255']]);
        if ($suggestion->status === 'pending') {
            $suggestion->update(['status' => 'rejected', 'review_note' => $data['review_note'] ?? null, 'reviewed_by' => $request->user()->id, 'reviewed_at' => now()]);
        }

        return back()->with('success', "{$suggestion->name} turned down.");
    }

    /** Spreadsheet with columns: name, lat, lng, category, aliases, description (first row = headings). */
    public function import(Request $request)
    {
        $request->validate(['file' => ['required', 'file', 'mimes:csv,txt', 'max:2048']]);
        $handle = fopen($request->file('file')->getRealPath(), 'r');
        $header = array_map(fn ($h) => strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', (string) $h))), fgetcsv($handle) ?: []);
        if (! in_array('name', $header, true) || ! in_array('lat', $header, true) || ! in_array('lng', $header, true)) {
            return back()->with('error', 'The first row must have the headings name, lat, lng (category, aliases, description are optional).');
        }

        [$added, $updated, $skipped] = [0, 0, []];
        $line = 1;
        while (($row = fgetcsv($handle)) !== false) {
            $line++;
            if (count(array_filter($row, fn ($v) => trim((string) $v) !== '')) === 0) {
                continue;
            }
            $r = array_combine($header, array_pad(array_slice($row, 0, count($header)), count($header), null));
            $name = trim((string) $r['name']);
            $lat = is_numeric($r['lat']) ? (float) $r['lat'] : null;
            $lng = is_numeric($r['lng']) ? (float) $r['lng'] : null;
            // Tanzania only: catches swapped or missing coordinates.
            if ($name === '' || $lat === null || $lng === null || $lat < -12 || $lat > -0.9 || $lng < 29 || $lng > 41) {
                $skipped[] = $line;
                continue;
            }
            $category = strtolower(trim((string) ($r['category'] ?? '')));
            $values = [
                'lat' => $lat, 'lng' => $lng,
                'category' => array_key_exists($category, Place::CATEGORIES) ? $category : 'other',
                'aliases' => self::cleanAliases($r['aliases'] ?? null),
                'description' => trim((string) ($r['description'] ?? '')) ?: null,
                'zone_id' => self::zoneFor($lat, $lng)?->id,
            ];
            $place = Place::where('name', $name)->where('zone_id', $values['zone_id'])->first();
            if ($place) {
                $place->update($values);
                $updated++;
            } else {
                Place::create($values + ['name' => mb_substr($name, 0, 120), 'active' => true, 'created_by' => $request->user()->id]);
                $added++;
            }
        }
        fclose($handle);

        $msg = "Import: {$added} added, {$updated} updated.";
        if ($skipped) {
            $msg .= ' Skipped rows (no name or coordinates outside Tanzania): '.implode(', ', array_slice($skipped, 0, 20)).(count($skipped) > 20 ? '…' : '');
        }

        return back()->with($skipped ? 'error' : 'success', $msg);
    }

    private function data(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'aliases' => ['nullable', 'string', 'max:255'],
            'category' => ['required', Rule::in(array_keys(Place::CATEGORIES))],
            'lat' => ['required', 'numeric', 'between:-12,-0.9'],
            'lng' => ['required', 'numeric', 'between:29,41'],
            'description' => ['nullable', 'string', 'max:255'],
        ], ['lat.required' => 'Click on the map to place the pin.', 'lat.between' => 'The pin must be inside Tanzania.', 'lng.between' => 'The pin must be inside Tanzania.']);

        return [
            'name' => trim($data['name']),
            'aliases' => self::cleanAliases($data['aliases'] ?? null),
            'category' => $data['category'],
            'lat' => (float) $data['lat'],
            'lng' => (float) $data['lng'],
            'description' => $data['description'] ?? null,
            'active' => $request->boolean('active', true),
            'zone_id' => self::zoneFor((float) $data['lat'], (float) $data['lng'])?->id,
        ];
    }

    private static function cleanAliases(?string $aliases): ?string
    {
        $list = collect(explode(',', (string) $aliases))->map(fn ($a) => trim($a))->filter()->unique()->implode(', ');

        return $list === '' ? null : mb_substr($list, 0, 255);
    }

    /** The city whose area holds the point (switched on or not). */
    private static function zoneFor(float $lat, float $lng): ?Zone
    {
        return Zone::all()->filter(fn (Zone $z) => $z->contains($lat, $lng))
            ->sortBy(fn (Zone $z) => \App\Services\Geo::distance($lat, $lng, (float) $z->center_lat, (float) $z->center_lng))->first();
    }
}
