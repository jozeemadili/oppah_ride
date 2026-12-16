<?php

use App\Models\Trip;
use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

// Everything for one person: trip offers (driver), trip changes (rider).
Broadcast::channel('user.{id}', fn (User $user, int $id) => $user->id === $id);

// One trip: its rider and its driver (status changes, driver position).
Broadcast::channel('trip.{id}', function (User $user, int $id) {
    $trip = Trip::find($id);

    return $trip && in_array($user->id, [$trip->rider_id, $trip->driver_id], true);
});
