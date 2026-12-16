<?php

namespace App\Services;

use App\Models\DriverProfile;
use App\Models\Trip;
use Illuminate\Support\Collection;

/**
 * Finds online drivers near a point. Positions live on driver_profiles
 * (updated every few seconds by the driver app); a bounding box narrows the
 * query and exact distance sorts the rest. At large scale this can move to
 * Redis GEO without changing callers.
 */
class DriverLocator
{
    /**
     * Free drivers of a vehicle type within $radiusKm, nearest first.
     *
     * @param  list<int>  $excludeUserIds
     * @return Collection<int, array{driver: DriverProfile, distance_m: float}>
     */
    public function nearby(float $lat, float $lng, int $categoryId, float $radiusKm, array $excludeUserIds = []): Collection
    {
        $dLat = $radiusKm / 111.0;
        $dLng = $radiusKm / (111.0 * max(0.2, cos(deg2rad($lat))));
        $fresh = now()->subSeconds(config('ride.dispatch.location_fresh_seconds'));

        return DriverProfile::query()
            ->with('user')
            ->where('status', 'approved')
            ->where('is_online', true)
            ->where('last_seen_at', '>=', $fresh)
            ->where('balance', '>', -Ledger::debtLimit()) // owes too much: no trips until paid
            ->whereBetween('last_lat', [$lat - $dLat, $lat + $dLat])
            ->whereBetween('last_lng', [$lng - $dLng, $lng + $dLng])
            ->whereNotIn('user_id', $excludeUserIds ?: [0])
            ->whereHas('user', fn ($q) => $q->where('status', 'active'))
            ->whereHas('currentVehicle', fn ($q) => $q->where('vehicle_category_id', $categoryId)->where('status', 'approved'))
            // not on a trip, not looking at another offer
            ->whereDoesntHave('user.tripsAsDriver', fn ($q) => $q->whereIn('status', Trip::ACTIVE))
            ->whereNotExists(fn ($q) => $q->from('trip_offers')
                ->whereColumn('trip_offers.driver_id', 'driver_profiles.user_id')
                ->where('trip_offers.status', 'sent')
                ->where('trip_offers.expires_at', '>', now()))
            ->get()
            ->map(fn (DriverProfile $d) => ['driver' => $d, 'distance_m' => Geo::distance($lat, $lng, (float) $d->last_lat, (float) $d->last_lng)])
            ->filter(fn ($row) => $row['distance_m'] <= $radiusKm * 1000)
            ->sortBy('distance_m')
            ->values();
    }

    /** Online drivers of each type near a point (for "3 drivers nearby"). */
    public function countNearby(float $lat, float $lng, float $radiusKm = 5): array
    {
        $dLat = $radiusKm / 111.0;
        $dLng = $radiusKm / (111.0 * max(0.2, cos(deg2rad($lat))));

        return DriverProfile::query()
            ->join('vehicles', fn ($j) => $j->on('vehicles.driver_profile_id', '=', 'driver_profiles.id')->where('vehicles.is_current', true))
            ->where('driver_profiles.status', 'approved')->where('driver_profiles.is_online', true)
            ->where('driver_profiles.balance', '>', -Ledger::debtLimit())
            ->where('driver_profiles.last_seen_at', '>=', now()->subSeconds(config('ride.dispatch.location_fresh_seconds')))
            ->whereBetween('driver_profiles.last_lat', [$lat - $dLat, $lat + $dLat])
            ->whereBetween('driver_profiles.last_lng', [$lng - $dLng, $lng + $dLng])
            ->groupBy('vehicles.vehicle_category_id')
            ->selectRaw('vehicles.vehicle_category_id, count(*) as total')
            ->pluck('total', 'vehicle_category_id')->map(fn ($v) => (int) $v)->all();
    }
}
