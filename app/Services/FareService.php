<?php

namespace App\Services;

use App\Models\FareRule;
use App\Models\SurgeRule;
use App\Models\Zone;

/**
 * Upfront prices: base + per km + per minute, at least the minimum fare,
 * times surge, rounded up to the nearest 100 TZS. The rider sees this price
 * before requesting (as on Bolt).
 */
class FareService
{
    public function price(FareRule $rule, int $distanceM, int $durationS, float $surge = 1.0): int
    {
        return $this->breakdown($rule, $distanceM, $durationS, $surge)['total'];
    }

    /**
     * The same price, part by part, for the receipt.
     *
     * @return array{base: int, distance: int, time: int, minimum_applied: bool, surge: float, surge_amount: int, rounding: int, total: int, km: float, minutes: int}
     */
    public function breakdown(FareRule $rule, int $distanceM, int $durationS, float $surge = 1.0): array
    {
        $distance = $rule->per_km * ($distanceM / 1000);
        $time = $rule->per_minute * ($durationS / 60);
        $raw = $rule->base_fare + $distance + $time;
        $beforeSurge = max($raw, $rule->minimum_fare);
        $fare = $beforeSurge * $surge;
        $step = config('ride.fares.round_to', 100);
        $total = (int) (ceil(round($fare, 2) / $step) * $step);

        return [
            'base' => (int) $rule->base_fare,
            'distance' => (int) round($distance),
            'time' => (int) round($time),
            'minimum_applied' => $raw < $rule->minimum_fare,
            'minimum_fare' => (int) $rule->minimum_fare,
            'surge' => round($surge, 2),
            'surge_amount' => (int) round($fare - $beforeSurge),
            'rounding' => (int) round($total - $fare),
            'total' => $total,
            'km' => round($distanceM / 1000, 1),
            'minutes' => (int) ceil($durationS / 60),
        ];
    }

    /** Highest surge running now in the zone for this vehicle type (or for all types). */
    public function surge(Zone $zone, int $categoryId): float
    {
        return (float) (SurgeRule::where('zone_id', $zone->id)
            ->where(fn ($q) => $q->whereNull('vehicle_category_id')->orWhere('vehicle_category_id', $categoryId))
            ->where('starts_at', '<=', now())->where('ends_at', '>', now())
            ->max('multiplier') ?? 1) ?: 1.0;
    }

    /**
     * A price for every vehicle type the zone has fares for.
     *
     * @return list<array{vehicle_category_id: int, code: string, name: string, description: ?string, seats: int, fare: int, surge: float}>
     */
    public function options(Zone $zone, int $distanceM, int $durationS): array
    {
        return FareRule::with('category')
            ->where('zone_id', $zone->id)->where('active', true)
            ->whereHas('category', fn ($q) => $q->where('active', true))
            ->get()
            ->sortBy('category.sort')
            ->map(function (FareRule $rule) use ($zone, $distanceM, $durationS) {
                $surge = max(1.0, $this->surge($zone, $rule->vehicle_category_id));

                return [
                    'vehicle_category_id' => $rule->vehicle_category_id,
                    'code' => $rule->category->code,
                    'name' => $rule->category->name,
                    'description' => $rule->category->description,
                    'seats' => $rule->category->seats,
                    'fare' => $this->price($rule, $distanceM, $durationS, $surge),
                    'surge' => round($surge, 2),
                ];
            })->values()->all();
    }
}
