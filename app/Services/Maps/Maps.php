<?php

namespace App\Services\Maps;

use Illuminate\Support\Facades\Cache;

/**
 * The maps provider chosen in config (ride.maps.driver), with caching so the
 * same search, address or route is not paid for (or rate-limited) twice.
 */
class Maps implements MapsProvider
{
    private MapsProvider $provider;

    public function __construct()
    {
        $this->provider = config('ride.maps.driver') === 'google' ? new GoogleMaps() : new OsmMaps();
    }

    public function search(string $query, ?float $nearLat = null, ?float $nearLng = null): array
    {
        $q = mb_strtolower(trim($query));
        // Nearby results only differ by area: ~10 km cells are enough.
        $near = $nearLat === null ? 'any' : round($nearLat, 1).','.round($nearLng, 1);

        return Cache::remember('maps:search:'.md5("{$q}|{$near}"), now()->addDay(), fn () => $this->provider->search($q, $nearLat, $nearLng));
    }

    public function reverse(float $lat, float $lng): ?array
    {
        // ~11 m cells
        $key = 'maps:reverse:'.round($lat, 4).','.round($lng, 4);
        $place = Cache::remember($key, now()->addDay(), fn () => $this->provider->reverse($lat, $lng) ?? false);

        return $place ? ['lat' => $lat, 'lng' => $lng] + $place : null;
    }

    public function route(array $points): array
    {
        // ~110 m cells, short life: traffic changes.
        $key = 'maps:route:'.md5(collect($points)->map(fn ($p) => round($p[0], 3).','.round($p[1], 3))->implode(';'));

        return Cache::remember($key, now()->addMinutes(10), fn () => $this->provider->route($points));
    }
}
