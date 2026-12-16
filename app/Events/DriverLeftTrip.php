<?php

namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/** The driver cancelled: their app leaves the trip (the rider's continues searching). */
class DriverLeftTrip implements ShouldBroadcastNow
{
    use Dispatchable;

    public function __construct(public int $tripId, public int $driverUserId) {}

    public function broadcastOn(): array
    {
        return [new PrivateChannel("user.{$this->driverUserId}")];
    }

    public function broadcastAs(): string
    {
        return 'trip.left';
    }

    public function broadcastWith(): array
    {
        return ['trip_id' => $this->tripId];
    }
}
