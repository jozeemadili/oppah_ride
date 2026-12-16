<?php

namespace App\Events;

use App\Models\TripOffer;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/** The offer on the driver's screen is no longer valid (expired, taken, cancelled). */
class OfferClosed implements ShouldBroadcastNow
{
    use Dispatchable;

    public function __construct(public TripOffer $offer) {}

    public function broadcastOn(): array
    {
        return [new PrivateChannel("user.{$this->offer->driver_id}")];
    }

    public function broadcastAs(): string
    {
        return 'offer.closed';
    }

    public function broadcastWith(): array
    {
        return ['offer_id' => $this->offer->id, 'status' => $this->offer->status];
    }
}
