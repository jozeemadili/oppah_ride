<?php

namespace App\Events;

use App\Models\TripMessage;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/** A chat message between rider and driver. */
class TripMessageSent implements ShouldBroadcastNow
{
    use Dispatchable;

    public function __construct(public TripMessage $message) {}

    public function broadcastOn(): array
    {
        return [new PrivateChannel("trip.{$this->message->trip_id}")];
    }

    public function broadcastAs(): string
    {
        return 'message.sent';
    }

    public function broadcastWith(): array
    {
        return \App\Services\TripPresenter::message($this->message);
    }
}
