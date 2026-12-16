<?php

namespace Tests\Unit;

use App\Services\Geo;
use PHPUnit\Framework\TestCase;

class GeoTest extends TestCase
{
    public function test_distance_posta_to_mlimani_city(): void
    {
        // ~7 km in a straight line
        $d = Geo::distance(-6.8163, 39.2803, -6.7728, 39.2207);
        $this->assertEqualsWithDelta(8170, $d, 300);
    }

    public function test_point_in_polygon(): void
    {
        $square = ['type' => 'Polygon', 'coordinates' => [[[39.0, -7.0], [39.5, -7.0], [39.5, -6.5], [39.0, -6.5], [39.0, -7.0]]]];
        $this->assertTrue(Geo::inPolygon(-6.8, 39.28, $square));
        $this->assertFalse(Geo::inPolygon(-3.38, 36.68, $square));
    }
}
