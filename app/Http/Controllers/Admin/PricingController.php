<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\FareRule;
use App\Models\SurgeRule;
use App\Models\VehicleCategory;
use App\Models\Zone;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Vehicle types, cities (zones), fares per city and type, and surge. */
class PricingController extends Controller
{
    public function categories()
    {
        return view('admin.pricing.categories', ['categories' => VehicleCategory::orderBy('sort')->get()]);
    }

    public function updateCategory(Request $request, VehicleCategory $category)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:40'],
            'description' => ['nullable', 'string', 'max:120'],
            'seats' => ['required', 'integer', 'min:1', 'max:20'],
            'sort' => ['required', 'integer', 'min:0', 'max:100'],
        ]);
        $category->update($data + ['active' => $request->boolean('active')]);

        return back()->with('success', "{$category->name} saved.");
    }

    public function zones()
    {
        return view('admin.pricing.zones', ['zones' => Zone::withCount('fareRules')->orderBy('name')->get()]);
    }

    public function storeZone(Request $request)
    {
        $zone = Zone::create($this->zoneData($request) + ['active' => false]);

        return redirect()->route('admin.pricing.zone', $zone)->with('success', "{$zone->name} added. Set its fares, then switch it on.");
    }

    public function zone(Zone $zone)
    {
        $categories = VehicleCategory::orderBy('sort')->get();
        $fares = $zone->fareRules()->get()->keyBy('vehicle_category_id');
        $surges = $zone->surgeRules()->with('zone')->where('ends_at', '>', now()->subDay())->orderByDesc('starts_at')->get();

        return view('admin.pricing.zone', compact('zone', 'categories', 'fares', 'surges'));
    }

    public function updateZone(Request $request, Zone $zone)
    {
        $zone->update($this->zoneData($request, $zone) + ['active' => $request->boolean('active')]);

        return back()->with('success', 'City saved.');
    }

    /** All fares of a city in one form: fares[category_id][field]. */
    public function updateFares(Request $request, Zone $zone)
    {
        $rules = [];
        foreach (['base_fare', 'per_km', 'per_minute', 'minimum_fare', 'cancellation_fee'] as $f) {
            $rules["fares.*.{$f}"] = ['required', 'integer', 'min:0', 'max:1000000'];
        }
        $rules['fares.*.commission_pct'] = ['required', 'numeric', 'min:0', 'max:50'];
        $data = $request->validate(['fares' => ['required', 'array']] + $rules);

        $valid = VehicleCategory::pluck('id')->all();
        foreach ($data['fares'] as $categoryId => $fare) {
            if (! in_array((int) $categoryId, $valid, true)) {
                continue;
            }
            FareRule::updateOrCreate(
                ['zone_id' => $zone->id, 'vehicle_category_id' => (int) $categoryId],
                $fare + ['active' => $request->boolean("fares.{$categoryId}.active")],
            );
        }

        return back()->with('success', "Fares for {$zone->name} saved.");
    }

    public function storeSurge(Request $request, Zone $zone)
    {
        $data = $request->validate([
            'vehicle_category_id' => ['nullable', Rule::exists('vehicle_categories', 'id')],
            'multiplier' => ['required', 'numeric', 'min:1.1', 'max:3'],
            'minutes' => ['required', 'integer', 'min:10', 'max:720'],
        ]);
        SurgeRule::create([
            'zone_id' => $zone->id,
            'vehicle_category_id' => $data['vehicle_category_id'] ?? null,
            'multiplier' => $data['multiplier'],
            'starts_at' => now(),
            'ends_at' => now()->addMinutes((int) $data['minutes']),
        ]);

        return back()->with('success', "Surge x{$data['multiplier']} is on for {$data['minutes']} minutes.");
    }

    public function endSurge(SurgeRule $surge)
    {
        if ($surge->ends_at->isFuture()) {
            $surge->update(['ends_at' => now()]);
        }

        return back()->with('success', 'Surge ended.');
    }

    private function zoneData(Request $request, ?Zone $zone = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:60', Rule::unique('zones', 'name')->ignore($zone?->id)],
            'center_lat' => ['required', 'numeric', 'between:-12,0'],   // Tanzania
            'center_lng' => ['required', 'numeric', 'between:29,41'],
            'radius_km' => ['required', 'integer', 'min:2', 'max:150'],
        ]);
    }
}
