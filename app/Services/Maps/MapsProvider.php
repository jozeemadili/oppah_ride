<?php

namespace App\Services\Maps;

/**
 * Where places are and how to drive between them. Points are [lat, lng].
 * Each method throws MapsException when the provider cannot answer.
 */
interface MapsProvider
{
    /** @return list<array{name: string, address: string, lat: float, lng: float}> */
    public function search(string $query, ?float $nearLat = null, ?float $nearLng = null): array;

    /** @return array{name: string, address: string, lat: float, lng: float}|null */
    public function reverse(float $lat, float $lng): ?array;

    /**
     * Driving route through the points in order (pickup, stops..., dropoff).
     *
     * @param  list<array{0: float, 1: float}>  $points
     * @return array{distance_m: int, duration_s: int, polyline: list<array{0: float, 1: float}>}
     */
    public function route(array $points): array;
}
