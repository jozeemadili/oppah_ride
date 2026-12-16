<?php

namespace App\Events;

use App\Models\TripOffer;
use App\Services\TripPresenter;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/** A trip is offered to one driver, who has a few seconds to accept. */
class TripOffered implements ShouldBroadcastNow
{
    use Dispatchable;

    public function __construct(public TripOffer $offer) {}

    public function broadcastOn(): array
    {
        return [new PrivateChannel("user.{$this->offer->driver_id}")];
    }

    public function broadcastAs(): string
    {
        return 'trip.offered';
    }

    public function broadcastWith(): array
    {
        return TripPresenter::offer($this->offer);
    }
}
