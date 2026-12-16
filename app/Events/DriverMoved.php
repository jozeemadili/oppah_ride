<?php

namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/** The driver's position during a trip, for the rider's map. */
class DriverMoved implements ShouldBroadcastNow
{
    use Dispatchable;

    public function __construct(public int $tripId, public float $lat, public float $lng, public ?float $heading = null, public ?int $etaS = null) {}

    public function broadcastOn(): array
    {
        return [new PrivateChannel("trip.{$this->tripId}")];
    }

    public function broadcastAs(): string
    {
        return 'driver.moved';
    }

    public function broadcastWith(): array
    {
        return ['trip_id' => $this->tripId, 'lat' => $this->lat, 'lng' => $this->lng, 'heading' => $this->heading, 'eta_s' => $this->etaS];
    }
}
