<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Trip;
use App\Services\TripPresenter;
use App\Services\TripService;
use Illuminate\Http\Request;

/** Chat between the rider and the driver of one trip (both apps). */
class TripMessagesController extends Controller
{
    public function index(Request $request, Trip $trip)
    {
        $me = $this->party($request, $trip);
        $trip->messages()->where('from_user_id', '!=', $me)->whereNull('read_at')->update(['read_at' => now()]);

        return ['data' => $trip->messages()->orderBy('id')->limit(200)->get()->map(fn ($m) => TripPresenter::message($m))];
    }

    public function store(Request $request, Trip $trip, TripService $trips)
    {
        $this->party($request, $trip);
        $data = $request->validate(['body' => ['required', 'string', 'max:500']]);

        return ['data' => TripPresenter::message($trips->message($trip, $request->user(), $data['body']))];
    }

    /** The rider app may read only its rider's trips, the driver app only its driver's. */
    private function party(Request $request, Trip $trip): int
    {
        $user = $request->user();
        $mine = $request->user()->tokenCan('driver') ? $trip->driver_id === $user->id : $trip->rider_id === $user->id;
        abort_unless($mine, 404);

        return $user->id;
    }
}
