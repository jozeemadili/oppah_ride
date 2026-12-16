<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\URL;

/** What the apps get about the signed-in user (login and GET me). */
class AppProfile
{
    public static function for(User $user, string $app): array
    {
        $data = [
            'app' => $app,
            'needs_name' => blank($user->name),
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'phone' => $user->phone,
                'email' => $user->email,
                'locale' => $user->locale,
            ],
        ];

        if ($app === 'rider') {
            $rider = $user->riderProfile;
            $data['rider'] = [
                'rating' => (float) ($rider->rating ?? 5),
                'trips_count' => (int) ($rider->trips_count ?? 0),
                'default_payment' => $rider->default_payment ?? 'cash',
            ];
        }

        if ($app === 'driver') {
            $data['driver'] = self::driver($user);
        }

        return $data;
    }

    public static function driver(User $user): array
    {
        $driver = $user->driverProfile()->with(['currentVehicle.category', 'documents'])->first();
        $types = config('ride.driver_documents');
        $documents = $driver ? $driver->documents->keyBy('type') : collect();
        $vehicle = $driver?->currentVehicle;

        $missing = collect($types)->filter(fn ($t, $type) => $t['required'] && ! $documents->has($type))->keys()->values();

        return [
            'status' => $driver->status ?? 'incomplete',
            'rejection_reason' => $driver?->rejection_reason,
            'licence_no' => $driver?->licence_no,
            'nida_no' => $driver?->nida_no,
            'zone_id' => $driver?->zone_id,
            'rating' => (float) ($driver->rating ?? 5),
            'balance' => (int) ($driver->balance ?? 0),
            'vehicle' => $vehicle ? [
                'id' => $vehicle->id,
                'vehicle_category_id' => $vehicle->vehicle_category_id,
                'category' => $vehicle->category?->name,
                'plate_no' => $vehicle->plate_no,
                'make' => $vehicle->make,
                'model' => $vehicle->model,
                'colour' => $vehicle->colour,
                'year' => $vehicle->year,
                'latra_no' => $vehicle->latra_no,
                'status' => $vehicle->status,
            ] : null,
            'documents' => collect($types)->map(fn ($t, $type) => [
                'type' => $type,
                'name_en' => $t['en'],
                'name_sw' => $t['sw'],
                'required' => $t['required'],
                'status' => $documents->get($type)?->status ?? 'missing',
                'notes' => $documents->get($type)?->notes,
            ])->values(),
            'missing_documents' => $missing,
            'details_done' => filled($user->name) && filled($driver?->licence_no) && filled($driver?->nida_no) && filled($driver?->zone_id),
            'vehicle_done' => (bool) $vehicle,
            'can_submit' => $driver && in_array($driver->status, ['incomplete', 'rejected'], true)
                && filled($user->name) && filled($driver->licence_no) && filled($driver->nida_no) && filled($driver->zone_id)
                && $vehicle && $missing->isEmpty(),
        ];
    }
}
