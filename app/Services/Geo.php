<?php

namespace App\Services;

/** Small geometry helpers. Points are [lat, lng] in degrees. */
class Geo
{
    /** Great-circle distance in metres. */
    public static function distance(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $r = 6371000;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return 2 * $r * asin(min(1, sqrt($a)));
    }

    /**
     * Is the point inside a GeoJSON Polygon / MultiPolygon (outer rings)?
     * Ray casting; good enough for city-sized areas.
     */
    public static function inPolygon(float $lat, float $lng, array $geojson): bool
    {
        $polygons = match ($geojson['type'] ?? null) {
            'Polygon' => [$geojson['coordinates']],
            'MultiPolygon' => $geojson['coordinates'],
            default => [],
        };
        foreach ($polygons as $rings) {
            $ring = $rings[0] ?? [];
            $inside = false;
            for ($i = 0, $j = count($ring) - 1; $i < count($ring); $j = $i++) {
                [$xi, $yi] = $ring[$i]; // GeoJSON: [lng, lat]
                [$xj, $yj] = $ring[$j];
                if ((($yi > $lat) !== ($yj > $lat)) && ($lng < ($xj - $xi) * ($lat - $yi) / (($yj - $yi) ?: 1e-12) + $xi)) {
                    $inside = ! $inside;
                }
            }
            if ($inside) {
                return true;
            }
        }

        return false;
    }
}
