<?php

namespace App\Events;

use App\Models\Trip;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/** The trip moved to a new status: both apps refresh it. */
class TripChanged implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets;

    public function __construct(public Trip $trip) {}

    public function broadcastOn(): array
    {
        return array_values(array_filter([
            new PrivateChannel("trip.{$this->trip->id}"),
            new PrivateChannel("user.{$this->trip->rider_id}"),
            $this->trip->driver_id ? new PrivateChannel("user.{$this->trip->driver_id}") : null,
        ]));
    }

    public function broadcastAs(): string
    {
        return 'trip.changed';
    }

    public function broadcastWith(): array
    {
        return ['trip_id' => $this->trip->id, 'status' => $this->trip->status];
    }
}
