<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Zone extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'polygon' => 'array',
            'active' => 'boolean',
        ];
    }

    public function fareRules(): HasMany { return $this->hasMany(FareRule::class); }
    public function surgeRules(): HasMany { return $this->hasMany(SurgeRule::class); }

    public function contains(float $lat, float $lng): bool
    {
        return $this->polygon
            ? \App\Services\Geo::inPolygon($lat, $lng, $this->polygon)
            : \App\Services\Geo::distance($lat, $lng, (float) $this->center_lat, (float) $this->center_lng) <= $this->radius_km * 1000;
    }

    /** The active zone a point is in (the nearest centre wins when areas overlap). */
    public static function at(float $lat, float $lng): ?self
    {
        return static::where('active', true)->get()
            ->filter(fn (self $z) => $z->contains($lat, $lng))
            ->sortBy(fn (self $z) => \App\Services\Geo::distance($lat, $lng, (float) $z->center_lat, (float) $z->center_lng))
            ->first();
    }
}
