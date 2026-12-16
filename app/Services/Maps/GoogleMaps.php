<?php

namespace App\Services\Maps;

use Illuminate\Support\Facades\Http;

/** Google Maps Platform: Places Text Search, Geocoding and Directions. */
class GoogleMaps implements MapsProvider
{
    private const BASE = 'https://maps.googleapis.com/maps/api';

    private function get(string $path, array $params): array
    {
        $key = config('ride.maps.google_key') ?: throw new MapsException('GOOGLE_MAPS_KEY is not set.');
        $res = Http::timeout(8)->get(self::BASE.$path, $params + ['key' => $key, 'language' => 'sw']);
        $status = $res->json('status');
        if (! $res->successful() || ! in_array($status, ['OK', 'ZERO_RESULTS'], true)) {
            throw new MapsException("Google {$path} failed: ".($status ?? 'HTTP '.$res->status()));
        }

        return $res->json();
    }

    public function search(string $query, ?float $nearLat = null, ?float $nearLng = null): array
    {
        $params = ['query' => $query, 'region' => 'tz'];
        if ($nearLat !== null && $nearLng !== null) {
            $params += ['location' => "{$nearLat},{$nearLng}", 'radius' => 50000];
        }

        return collect($this->get('/place/textsearch/json', $params)['results'] ?? [])->take(8)->map(fn ($p) => [
            'name' => $p['name'],
            'address' => $p['formatted_address'] ?? $p['name'],
            'lat' => (float) $p['geometry']['location']['lat'],
            'lng' => (float) $p['geometry']['location']['lng'],
        ])->values()->all();
    }

    public function reverse(float $lat, float $lng): ?array
    {
        $first = $this->get('/geocode/json', ['latlng' => "{$lat},{$lng}"])['results'][0] ?? null;
        if (! $first) {
            return null;
        }
        $parts = explode(',', $first['formatted_address']);

        return ['name' => trim($parts[0]), 'address' => trim(implode(',', array_slice($parts, 1))) ?: $first['formatted_address'], 'lat' => $lat, 'lng' => $lng];
    }

    public function route(array $points): array
    {
        $fmt = fn ($p) => "{$p[0]},{$p[1]}";
        $params = ['origin' => $fmt($points[0]), 'destination' => $fmt(end($points)), 'mode' => 'driving'];
        if (count($points) > 2) {
            $params['waypoints'] = collect(array_slice($points, 1, -1))->map($fmt)->implode('|');
        }
        $route = $this->get('/directions/json', $params)['routes'][0] ?? throw new MapsException('No route found.');

        return [
            'distance_m' => (int) collect($route['legs'])->sum('distance.value'),
            'duration_s' => (int) collect($route['legs'])->sum('duration.value'),
            'polyline' => self::decode($route['overview_polyline']['points']),
        ];
    }

    /** Google's encoded polyline -> [[lat, lng], ...] */
    public static function decode(string $encoded): array
    {
        $points = [];
        $index = $lat = $lng = 0;
        $len = strlen($encoded);
        while ($index < $len) {
            foreach (['lat', 'lng'] as $axis) {
                $result = $shift = 0;
                do {
                    $b = ord($encoded[$index++]) - 63;
                    $result |= ($b & 0x1F) << $shift;
                    $shift += 5;
                } while ($b >= 0x20);
                $delta = ($result & 1) ? ~($result >> 1) : ($result >> 1);
                $$axis += $delta;
            }
            $points[] = [round($lat / 1e5, 6), round($lng / 1e5, 6)];
        }

        return $points;
    }
}
