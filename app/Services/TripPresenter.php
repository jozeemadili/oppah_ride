<?php

namespace App\Services;

use App\Models\Trip;
use App\Models\TripMessage;
use App\Models\TripOffer;

/** What each app is shown about a trip. Riders see the driver and vehicle; drivers see the rider's first name. */
class TripPresenter
{
    public static function base(Trip $trip): array
    {
        return [
            'id' => $trip->id,
            'code' => $trip->code,
            'status' => $trip->status,
            'category' => ['id' => $trip->vehicle_category_id, 'code' => $trip->category?->code, 'name' => $trip->category?->name],
            'pickup' => ['lat' => (float) $trip->pickup_lat, 'lng' => (float) $trip->pickup_lng, 'address' => $trip->pickup_address],
            'dropoff' => ['lat' => (float) $trip->dropoff_lat, 'lng' => (float) $trip->dropoff_lng, 'address' => $trip->dropoff_address],
            'distance_m' => $trip->distance_m ?? $trip->estimated_distance_m,
            'duration_s' => $trip->duration_s ?? $trip->estimated_duration_s,
            'fare' => $trip->final_fare ?? $trip->estimated_fare,
            'surge' => (float) $trip->surge_multiplier,
            'payment_method' => $trip->payment_method,
            'cancellation_fee' => $trip->cancellation_fee,
            'cancelled_by' => $trip->cancelled_by,
            'polyline' => $trip->route_polyline ?? [],
            'stops' => $trip->stops->map(fn ($s) => [
                'id' => $s->id, 'lat' => (float) $s->lat, 'lng' => (float) $s->lng, 'address' => $s->address, 'reached' => $s->reached_at !== null,
            ])->values()->all(),
            'eta_s' => self::eta($trip),
            'fare_breakdown' => $trip->fare_breakdown,
            'destination_changes' => $trip->destination_changes,
            'times' => collect(['created_at', 'assigned_at', 'arrived_at', 'started_at', 'completed_at', 'cancelled_at'])
                ->mapWithKeys(fn ($f) => [$f => $trip->$f?->toIso8601String()])->all(),
        ];
    }

    /** Seconds left, counting down from the last maps answer (null when it means nothing now). */
    public static function eta(Trip $trip): ?int
    {
        if ($trip->eta_s === null || $trip->eta_at === null || ! in_array($trip->status, [Trip::DRIVER_ASSIGNED, Trip::IN_PROGRESS], true)) {
            return null;
        }

        return max(0, $trip->eta_s - (int) $trip->eta_at->diffInSeconds(now()));
    }

    public static function message(TripMessage $m): array
    {
        return ['id' => $m->id, 'trip_id' => $m->trip_id, 'from_user_id' => $m->from_user_id, 'body' => $m->body, 'created_at' => $m->created_at->toIso8601String()];
    }

    private static function unread(Trip $trip, int $viewerId): int
    {
        return $trip->messages()->where('from_user_id', '!=', $viewerId)->whereNull('read_at')->count();
    }

    public static function forRider(Trip $trip): array
    {
        $trip->loadMissing(['driver.driverProfile', 'vehicle', 'category', 'ratings', 'stops', 'rider.riderProfile']);
        $driver = $trip->driver;
        $profile = $driver?->driverProfile;

        return self::base($trip) + [
            'driver' => $driver ? [
                'name' => $driver->name,
                'phone' => in_array($trip->status, [Trip::DRIVER_ASSIGNED, Trip::DRIVER_ARRIVED, Trip::IN_PROGRESS], true) ? $driver->phone : null,
                'rating' => round((float) $profile?->rating, 1),
                'trips_count' => (int) $profile?->trips_count,
                'lat' => $profile?->last_lat !== null ? (float) $profile->last_lat : null,
                'lng' => $profile?->last_lng !== null ? (float) $profile->last_lng : null,
                'heading' => $profile?->last_heading !== null ? (float) $profile->last_heading : null,
            ] : null,
            'vehicle' => $trip->vehicle ? [
                'plate_no' => $trip->vehicle->plate_no,
                'make' => $trip->vehicle->make,
                'model' => $trip->vehicle->model,
                'colour' => $trip->vehicle->colour,
            ] : null,
            'rated' => $trip->ratings->contains('from_user_id', $trip->rider_id),
            'unread' => self::unread($trip, $trip->rider_id),
            'previous_fees' => $trip->status === Trip::COMPLETED ? $trip->previous_fees : max(0, -(int) ($trip->rider?->riderProfile?->balance ?? 0)),
        ];
    }

    public static function forDriver(Trip $trip): array
    {
        $trip->loadMissing(['rider.riderProfile', 'category', 'ratings', 'zone', 'stops']);
        $commission = $trip->commission;

        return self::base($trip) + [
            'rider' => [
                'name' => $trip->passenger_name ?: $trip->rider?->name,
                'phone' => in_array($trip->status, [Trip::DRIVER_ASSIGNED, Trip::DRIVER_ARRIVED, Trip::IN_PROGRESS], true)
                    ? ($trip->passenger_phone ?: $trip->rider?->phone) : null,
                'rating' => round((float) ($trip->rider?->riderProfile?->rating ?? 5), 1),
            ],
            'commission' => $commission,
            // cash to take from the rider: the fare plus any old cancellation fee
            'collect' => ($trip->final_fare ?? $trip->estimated_fare) + ($trip->status === Trip::COMPLETED
                ? $trip->previous_fees : max(0, -(int) ($trip->rider?->riderProfile?->balance ?? 0))),
            'earning' => $commission === null ? null : ($trip->final_fare ?? $trip->estimated_fare) - $commission,
            'rated' => $trip->ratings->contains('from_user_id', $trip->driver_id),
            'unread' => $trip->driver_id ? self::unread($trip, $trip->driver_id) : 0,
        ];
    }

    public static function offer(TripOffer $offer): array
    {
        $trip = $offer->trip()->with('category', 'rider.riderProfile')->first();

        return [
            'offer_id' => $offer->id,
            'trip_id' => $trip->id,
            'expires_at' => $offer->expires_at->toIso8601String(),
            'seconds' => max(0, (int) now()->diffInSeconds($offer->expires_at, false)),
            'distance_to_pickup_m' => $offer->distance_m,
            'pickup' => ['lat' => (float) $trip->pickup_lat, 'lng' => (float) $trip->pickup_lng, 'address' => $trip->pickup_address],
            'dropoff' => ['lat' => (float) $trip->dropoff_lat, 'lng' => (float) $trip->dropoff_lng, 'address' => $trip->dropoff_address],
            'trip_distance_m' => $trip->estimated_distance_m,
            'stops' => $trip->stops()->count(),
            'fare' => $trip->estimated_fare,
            'payment_method' => $trip->payment_method,
            'category' => $trip->category?->name,
            'rider_rating' => round((float) ($trip->rider?->riderProfile?->rating ?? 5), 1),
        ];
    }

    /** A completed trip's receipt (app screen and admin PDF). */
    public static function receipt(Trip $trip): array
    {
        $trip->loadMissing(['driver', 'vehicle', 'category', 'stops', 'zone']);

        return [
            'code' => $trip->code,
            'date' => $trip->completed_at?->toIso8601String(),
            'from' => $trip->pickup_address,
            'stops' => $trip->stops->pluck('address')->all(),
            'to' => $trip->dropoff_address,
            'distance_km' => round(($trip->distance_m ?? $trip->estimated_distance_m) / 1000, 1),
            'duration_min' => (int) ceil(($trip->duration_s ?? $trip->estimated_duration_s) / 60),
            'category' => $trip->category?->name,
            'driver' => $trip->driver?->name,
            'plate_no' => $trip->vehicle?->plate_no,
            'breakdown' => $trip->fare_breakdown,
            'total' => $trip->final_fare,
            'previous_fees' => $trip->previous_fees,
            'paid' => $trip->final_fare + $trip->previous_fees,
            'payment_method' => $trip->payment_method,
            'city' => $trip->zone?->name,
        ];
    }
}
