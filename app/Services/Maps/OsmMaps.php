<?php

namespace App\Services\Maps;

use Illuminate\Support\Facades\Http;

/** OpenStreetMap: Nominatim for places, OSRM for routes. */
class OsmMaps implements MapsProvider
{
    private function http()
    {
        return Http::timeout(8)->withHeaders([
            'User-Agent' => config('ride.maps.user_agent'),
            'Accept-Language' => config('ride.maps.language'),
        ]);
    }

    public function search(string $query, ?float $nearLat = null, ?float $nearLng = null): array
    {
        $params = [
            'q' => $query, 'format' => 'jsonv2', 'addressdetails' => 1, 'limit' => 8,
            'countrycodes' => config('ride.maps.country'),
        ];
        if ($nearLat !== null && $nearLng !== null) {
            // Prefer results within ~50 km, without excluding the rest.
            $params['viewbox'] = implode(',', [$nearLng - 0.45, $nearLat + 0.45, $nearLng + 0.45, $nearLat - 0.45]);
        }

        $res = $this->http()->get(rtrim(config('ride.maps.nominatim_url'), '/').'/search', $params);
        if (! $res->successful()) {
            throw new MapsException('Place search failed: HTTP '.$res->status());
        }

        return collect($res->json())->map(fn ($p) => $this->place($p))->filter()->values()->all();
    }

    public function reverse(float $lat, float $lng): ?array
    {
        $res = $this->http()->get(rtrim(config('ride.maps.nominatim_url'), '/').'/reverse', [
            'lat' => $lat, 'lon' => $lng, 'format' => 'jsonv2', 'addressdetails' => 1, 'zoom' => 18,
        ]);
        if (! $res->successful()) {
            throw new MapsException('Address lookup failed: HTTP '.$res->status());
        }
        $place = $this->place($res->json() ?? []);

        return $place ? ['lat' => $lat, 'lng' => $lng] + $place : null;
    }

    public function route(array $points): array
    {
        $coords = collect($points)->map(fn ($p) => round($p[1], 6).','.round($p[0], 6))->implode(';');
        $res = $this->http()->get(rtrim(config('ride.maps.osrm_url'), '/')."/route/v1/driving/{$coords}", [
            'overview' => 'full', 'geometries' => 'geojson',
        ]);
        $route = $res->json('routes.0');
        if (! $res->successful() || $res->json('code') !== 'Ok' || ! $route) {
            throw new MapsException('Route failed: '.($res->json('code') ?? 'HTTP '.$res->status()));
        }

        return [
            'distance_m' => (int) round($route['distance']),
            'duration_s' => (int) round($route['duration']),
            // GeoJSON is [lng, lat]
            'polyline' => array_map(fn ($c) => [round($c[1], 6), round($c[0], 6)], $route['geometry']['coordinates']),
        ];
    }

    /** Nominatim result -> short name + readable address. */
    private function place(array $p): ?array
    {
        if (! isset($p['lat'], $p['lon'])) {
            return null;
        }
        $a = $p['address'] ?? [];
        $name = $p['name'] ?? null;
        if (blank($name)) {
            $name = trim(($a['road'] ?? '').' '.($a['house_number'] ?? '')) ?: ($a['suburb'] ?? $a['neighbourhood'] ?? $a['city'] ?? 'Mahali');
        }
        $area = collect([$a['road'] ?? null, $a['suburb'] ?? $a['neighbourhood'] ?? null, $a['city'] ?? $a['town'] ?? $a['state'] ?? null])
            ->filter()->reject(fn ($v) => $v === $name)->unique()->implode(', ');

        return ['name' => $name, 'address' => $area ?: ($p['display_name'] ?? $name), 'lat' => (float) $p['lat'], 'lng' => (float) $p['lon']];
    }
}
