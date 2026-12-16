<?php

namespace App\Http\Controllers\Api;

use App\Events\DriverMoved;
use App\Http\Controllers\Controller;
use App\Models\Trip;
use App\Models\TripLocation;
use App\Models\TripOffer;
use App\Models\User;
use App\Services\DispatchService;
use App\Services\Realtime;
use App\Services\TripPresenter;
use App\Services\TripService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Driver side: go online, send position, answer offers, move the trip along. */
class DriverTripsController extends Controller
{
    public function __construct(private TripService $trips) {}

    /** Everything the driver home needs in one call (also the polling fallback). */
    public function state(Request $request, DispatchService $dispatch)
    {
        $user = $this->approved($request);
        $profile = $user->driverProfile;

        $trip = Trip::where('driver_id', $user->id)->active()->latest('id')->first();
        $offer = $trip ? null : TripOffer::where('driver_id', $user->id)->where('status', 'sent')->where('expires_at', '>', now())->latest('id')->first();
        // keep searches moving even when the queue worker lags
        TripOffer::where('driver_id', $user->id)->where('status', 'sent')->where('expires_at', '<', now()->subSeconds(3))
            ->with('trip')->get()->each(fn ($o) => $dispatch->tick($o->trip));

        $today = Trip::where('driver_id', $user->id)->where('status', Trip::COMPLETED)->where('completed_at', '>=', today());

        return [
            'online' => $profile->is_online,
            'trip' => $trip ? TripPresenter::forDriver($trip) : null,
            'offer' => $offer ? TripPresenter::offer($offer) : null,
            'today' => [
                'trips' => (clone $today)->count(),
                'earnings' => (int) (clone $today)->sum('final_fare') - (int) (clone $today)->sum('commission'),
            ],
            'balance' => $profile->balance,
            'debt' => [
                'owed' => max(0, -$profile->balance),
                'limit' => \App\Services\Ledger::debtLimit(),
                'warn_at' => (int) config('ride.finance.warn_at'),
                'blocked' => \App\Services\Ledger::blocked($profile),
                'how_to_pay' => str_replace('{ref}', \App\Services\Phone::pretty($user->phone), config('ride.finance.pay_instructions.'.($user->locale === 'en' ? 'en' : 'sw'))),
            ],
            'rating' => round((float) $profile->rating, 1),
            'acceptance_rate' => round((float) $profile->acceptance_rate),
        ];
    }

    public function online(Request $request)
    {
        $user = $this->approved($request);
        $data = $request->validate([
            'online' => ['required', 'boolean'],
            'lat' => ['required_if:online,true', 'nullable', 'numeric', 'between:-90,90'],
            'lng' => ['required_if:online,true', 'nullable', 'numeric', 'between:-180,180'],
        ]);

        if (! $data['online'] && Trip::where('driver_id', $user->id)->active()->exists()) {
            throw ValidationException::withMessages(['online' => 'Finish your trip first. / Maliza safari yako kwanza.']);
        }
        if ($data['online'] && \App\Services\Ledger::blocked($user->driverProfile)) {
            $owe = number_format(-$user->driverProfile->balance);
            throw ValidationException::withMessages(['online' => "Pay your commission (TZS {$owe}) to get trips again. / Lipa kamisheni (TZS {$owe}) ili upate safari tena."]);
        }
        if ($data['online'] && $user->driverProfile->currentVehicle?->status !== 'approved') {
            throw ValidationException::withMessages(['online' => 'Your vehicle is not approved. / Chombo chako hakijaidhinishwa.']);
        }

        $user->driverProfile->update(array_filter([
            'is_online' => $data['online'],
            'last_lat' => $data['lat'] ?? null,
            'last_lng' => $data['lng'] ?? null,
            'last_seen_at' => now(),
        ], fn ($v) => $v !== null));

        return ['online' => (bool) $data['online']];
    }

    /** Sent every few seconds while online. During a trip it is also kept and shown to the rider. */
    public function location(Request $request)
    {
        $user = $this->approved($request);
        $data = $request->validate([
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
            'heading' => ['nullable', 'numeric', 'between:0,360'],
        ]);

        $user->driverProfile->update([
            'last_lat' => $data['lat'], 'last_lng' => $data['lng'],
            'last_heading' => $data['heading'] ?? null, 'last_seen_at' => now(),
        ]);

        $trip = Trip::where('driver_id', $user->id)->whereIn('status', [Trip::DRIVER_ASSIGNED, Trip::DRIVER_ARRIVED, Trip::IN_PROGRESS])->first();
        if ($trip) {
            TripLocation::create(['trip_id' => $trip->id, 'lat' => $data['lat'], 'lng' => $data['lng'], 'recorded_at' => now()]);
            $eta = $this->trips->updateEta($trip, (float) $data['lat'], (float) $data['lng']);
            Realtime::send(new DriverMoved($trip->id, (float) $data['lat'], (float) $data['lng'], isset($data['heading']) ? (float) $data['heading'] : null, $eta));
        }

        return ['ok' => true];
    }

    public function accept(Request $request, TripOffer $offer)
    {
        return ['data' => TripPresenter::forDriver($this->trips->accept($offer, $this->approved($request)))];
    }

    public function decline(Request $request, TripOffer $offer)
    {
        $this->trips->decline($offer, $this->approved($request));

        return ['ok' => true];
    }

    public function show(Request $request, Trip $trip)
    {
        $user = $this->approved($request);
        abort_unless($trip->driver_id === $user->id, 404);

        return ['data' => TripPresenter::forDriver($trip)];
    }

    public function arrived(Request $request, Trip $trip)
    {
        return ['data' => TripPresenter::forDriver($this->trips->arrived($trip, $this->approved($request)))];
    }

    public function start(Request $request, Trip $trip)
    {
        return ['data' => TripPresenter::forDriver($this->trips->start($trip, $this->approved($request)))];
    }

    public function reachStop(Request $request, Trip $trip, int $stop)
    {
        return ['data' => TripPresenter::forDriver($this->trips->reachStop($trip, $this->approved($request), $stop))];
    }

    public function complete(Request $request, Trip $trip)
    {
        return ['data' => TripPresenter::forDriver($this->trips->complete($trip, $this->approved($request)))];
    }

    public function cancel(Request $request, Trip $trip)
    {
        $user = $this->approved($request);
        abort_unless($trip->driver_id === $user->id, 404);
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:250']]);
        $this->trips->cancel($trip, $user, $data['reason'] ?? null);

        return ['ok' => true];
    }

    public function rate(Request $request, Trip $trip)
    {
        $user = $this->approved($request);
        abort_unless($trip->driver_id === $user->id, 404);
        $data = $request->validate(['stars' => ['required', 'integer', 'between:1,5'], 'comment' => ['nullable', 'string', 'max:250']]);
        $this->trips->rate($trip, $user, $data['stars'], $data['comment'] ?? null);

        return ['message' => 'Thank you! / Asante!'];
    }

    /** Money: this week and today, and every ledger row (commission, payments...). */
    public function earnings(Request $request)
    {
        $user = $this->approved($request);
        $done = fn ($from) => Trip::where('driver_id', $user->id)->where('status', Trip::COMPLETED)->where('completed_at', '>=', $from);
        $sum = fn ($from) => [
            'trips' => $done($from)->count(),
            'fares' => (int) $done($from)->sum('final_fare'),
            'commission' => (int) $done($from)->sum('commission'),
            'earnings' => (int) $done($from)->sum('final_fare') - (int) $done($from)->sum('commission'),
        ];
        $entries = \App\Models\LedgerEntry::where('user_id', $user->id)->where('account', 'driver')->with('trip:id,code')->latest('id')->paginate(30);

        return [
            'today' => $sum(today()),
            'week' => $sum(now()->startOfWeek()),
            'balance' => $user->driverProfile->balance,
            'entries' => $entries->getCollection()->map(fn ($e) => [
                'id' => $e->id, 'type' => $e->type, 'amount' => $e->amount, 'balance_after' => $e->balance_after,
                'trip_code' => $e->trip?->code, 'method' => $e->method, 'reference' => $e->reference,
                'created_at' => $e->created_at->toIso8601String(),
            ]),
            'next_page' => $entries->hasMorePages() ? $entries->currentPage() + 1 : null,
        ];
    }

    public function index(Request $request)
    {
        $user = $this->approved($request);
        $trips = Trip::where('driver_id', $user->id)->whereIn('status', [Trip::COMPLETED, Trip::CANCELLED])
            ->with(['category', 'rider.riderProfile', 'ratings', 'zone'])->latest('id')->paginate(20);

        return [
            'data' => $trips->getCollection()->map(fn (Trip $t) => TripPresenter::forDriver($t)),
            'next_page' => $trips->hasMorePages() ? $trips->currentPage() + 1 : null,
        ];
    }

    private function approved(Request $request): User
    {
        $user = $request->user();
        abort_unless($user->driverProfile?->status === 'approved', 403, 'Your account is not approved. / Akaunti yako haijaidhinishwa.');

        return $user;
    }
}
