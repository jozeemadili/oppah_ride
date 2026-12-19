<?php

namespace App\Services;

use App\Events\OfferClosed;
use App\Events\TripChanged;
use App\Events\TripMessageSent;
use App\Models\Rating;
use App\Models\Trip;
use App\Models\TripMessage;
use App\Models\TripOffer;
use App\Models\User;
use App\Models\VehicleCategory;
use App\Models\Zone;
use App\Services\Maps\Maps;
use App\Services\Maps\MapsException;
use App\Services\Push\Notifier;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Every change of a trip's status goes through here, inside a transaction
 * with the trip row locked, so two drivers can never take the same trip and
 * a cancelled trip can never be started.
 *
 *   searching -> driver_assigned -> driver_arrived -> in_progress -> completed
 *   (any of the first three) -> cancelled;   searching -> no_driver_found
 */
class TripService
{
    public function __construct(
        private Maps $maps,
        private FareService $fares,
        private DispatchService $dispatch,
        private Notifier $push,
        private Sms $sms,
        private Ledger $ledger,
    ) {}

    public const MAX_STOPS = 2;

    public const MAX_DESTINATION_CHANGES = 3;

    /**
     * The rider asks for a ride, with up to two stops on the way. The price is
     * worked out again here; the app's number is never trusted.
     *
     * @param  list<array{lat: float, lng: float, address: string}>  $stops
     */
    public function request(User $rider, array $pickup, array $dropoff, int $categoryId, string $payment = 'cash', array $stops = []): Trip
    {
        $going = Trip::where('rider_id', $rider->id)->active()->latest('id')->first();
        if ($going) {
            // The same request again (double tap, or the app timed out and retried):
            // answer with the trip already looking for a driver instead of an error.
            $same = $going->status === Trip::SEARCHING
                && $going->vehicle_category_id === $categoryId
                && Geo::distance((float) $going->pickup_lat, (float) $going->pickup_lng, $pickup['lat'], $pickup['lng']) < 100
                && Geo::distance((float) $going->dropoff_lat, (float) $going->dropoff_lng, $dropoff['lat'], $dropoff['lng']) < 100;
            if ($same) {
                return $going;
            }
            throw ValidationException::withMessages(['trip' => 'You already have a trip going on. / Tayari una safari inayoendelea.']);
        }
        if (count($stops) > self::MAX_STOPS) {
            throw ValidationException::withMessages(['stops' => 'At most two stops. / Vituo viwili tu vinaruhusiwa.']);
        }

        $zone = Zone::at($pickup['lat'], $pickup['lng']);
        $outside = collect([...$stops, $dropoff])->contains(fn ($p) => ! $zone?->contains($p['lat'], $p['lng']));
        if (! $zone || $outside) {
            throw ValidationException::withMessages(['pickup' => 'Oppah Ride is not available for this trip. / Oppah Ride haipatikani kwa safari hii.']);
        }
        $category = VehicleCategory::where('active', true)->find($categoryId);
        $rule = $category ? $zone->fareRules()->where('vehicle_category_id', $category->id)->where('active', true)->first() : null;
        if (! $rule) {
            throw ValidationException::withMessages(['vehicle_category_id' => 'This ride type is not available here. / Aina hii ya usafiri haipatikani hapa.']);
        }

        // Nobody free nearby: say so now rather than search for two minutes.
        $radius = max(config('ride.dispatch.search_radius_km'));
        if (app(DriverLocator::class)->nearby($pickup['lat'], $pickup['lng'], $category->id, $radius)->isEmpty()) {
            throw ValidationException::withMessages(['driver' => 'No driver is free near you right now. Please try again in a few minutes. / Hakuna dereva aliyepatikana karibu yako kwa sasa. Tafadhali jaribu tena baada ya dakika chache.']);
        }

        $route = $this->route([$pickup, ...$stops, $dropoff]);
        $surge = max(1.0, $this->fares->surge($zone, $category->id));
        $breakdown = $this->fares->breakdown($rule, $route['distance_m'], $route['duration_s'], $surge);

        $trip = DB::transaction(function () use ($rider, $category, $zone, $pickup, $dropoff, $stops, $route, $surge, $breakdown, $payment) {
            $trip = Trip::create([
                'code' => $this->code(),
                'rider_id' => $rider->id,
                'vehicle_category_id' => $category->id,
                'zone_id' => $zone->id,
                'status' => Trip::SEARCHING,
                'pickup_lat' => $pickup['lat'], 'pickup_lng' => $pickup['lng'], 'pickup_address' => Str::limit($pickup['address'], 250),
                'dropoff_lat' => $dropoff['lat'], 'dropoff_lng' => $dropoff['lng'], 'dropoff_address' => Str::limit($dropoff['address'], 250),
                'estimated_distance_m' => $route['distance_m'],
                'estimated_duration_s' => $route['duration_s'],
                'route_polyline' => $route['polyline'],
                'estimated_fare' => $breakdown['total'],
                'fare_breakdown' => $breakdown,
                'surge_multiplier' => $surge,
                'payment_method' => $payment,
            ]);
            foreach (array_values($stops) as $i => $stop) {
                $trip->stops()->create(['position' => $i + 1, 'lat' => $stop['lat'], 'lng' => $stop['lng'], 'address' => Str::limit($stop['address'], 250)]);
            }

            return $trip;
        });

        // Popular places rise to the top of the rider's list.
        foreach ([$pickup, $dropoff] as $point) {
            \App\Models\Place::near((float) $point['lat'], (float) $point['lng'], 40)->first()?->increment('uses');
        }

        $this->dispatch->next($trip);

        return $trip->fresh();
    }

    /**
     * The rider picks a new destination (before or during the ride). The
     * upfront price is worked out again for the whole trip; the driver is told.
     */
    public function changeDestination(Trip $trip, User $rider, array $dropoff): Trip
    {
        $trip = DB::transaction(function () use ($trip, $rider, $dropoff) {
            $trip = Trip::whereKey($trip->id)->lockForUpdate()->first();
            if ($trip->rider_id !== $rider->id || ! in_array($trip->status, [Trip::SEARCHING, Trip::DRIVER_ASSIGNED, Trip::DRIVER_ARRIVED, Trip::IN_PROGRESS], true)) {
                throw ValidationException::withMessages(['trip' => 'The destination cannot be changed now. / Huwezi kubadilisha unakoenda sasa.']);
            }
            if ($trip->destination_changes >= self::MAX_DESTINATION_CHANGES) {
                throw ValidationException::withMessages(['trip' => 'You have changed the destination too many times. / Umebadilisha unakoenda mara nyingi mno.']);
            }
            if (! $trip->zone?->contains($dropoff['lat'], $dropoff['lng'])) {
                throw ValidationException::withMessages(['dropoff' => "Trips must end inside {$trip->zone?->name}. / Safari lazima iishie ndani ya {$trip->zone?->name}."]);
            }

            $stops = $trip->stops()->whereNull('reached_at')->get()->map(fn ($s) => ['lat' => (float) $s->lat, 'lng' => (float) $s->lng])->all();
            $route = $this->route([['lat' => (float) $trip->pickup_lat, 'lng' => (float) $trip->pickup_lng], ...$stops, $dropoff]);
            $rule = $trip->zone->fareRules()->where('vehicle_category_id', $trip->vehicle_category_id)->firstOrFail();
            $breakdown = $this->fares->breakdown($rule, $route['distance_m'], $route['duration_s'], (float) $trip->surge_multiplier);

            $trip->update([
                'dropoff_lat' => $dropoff['lat'], 'dropoff_lng' => $dropoff['lng'], 'dropoff_address' => Str::limit($dropoff['address'], 250),
                'estimated_distance_m' => $route['distance_m'],
                'estimated_duration_s' => $route['duration_s'],
                'route_polyline' => $route['polyline'],
                'estimated_fare' => $breakdown['total'],
                'fare_breakdown' => $breakdown,
                'destination_changes' => $trip->destination_changes + 1,
                'eta_at' => null,
            ]);

            return $trip;
        });

        Realtime::send(new TripChanged($trip));
        if ($trip->driver) {
            $fare = number_format($trip->estimated_fare);
            $this->push->send($trip->driver, 'driver',
                ['en' => 'New destination', 'sw' => 'Unakoenda pamebadilika'],
                ['en' => "Now to {$trip->dropoff_address}. New price TZS {$fare}.", 'sw' => "Sasa ni {$trip->dropoff_address}. Bei mpya TZS {$fare}."],
                ['type' => 'trip', 'trip_id' => (string) $trip->id]);
        }

        return $trip;
    }

    /** The driver passed a stop on the way. */
    public function reachStop(Trip $trip, User $driver, int $stopId): Trip
    {
        $trip = DB::transaction(function () use ($trip, $driver, $stopId) {
            $trip = $this->locked($trip, $driver, [Trip::IN_PROGRESS]);
            $stop = $trip->stops()->whereKey($stopId)->whereNull('reached_at')->first();
            if (! $stop) {
                throw ValidationException::withMessages(['stop' => 'This stop is already done. / Kituo hiki kimeshapita.']);
            }
            $stop->update(['reached_at' => now()]);
            $trip->update(['eta_at' => null]);

            return $trip;
        });
        Realtime::send(new TripChanged($trip));

        return $trip;
    }

    /**
     * Minutes until the driver reaches the rider (or, during the ride, the
     * next stop / the destination). Asked of the maps service at most every
     * 30 seconds per trip; in between it counts down.
     */
    public function updateEta(Trip $trip, float $lat, float $lng): ?int
    {
        $target = match ($trip->status) {
            Trip::DRIVER_ASSIGNED => [(float) $trip->pickup_lat, (float) $trip->pickup_lng],
            Trip::IN_PROGRESS => ($s = $trip->nextStop()) ? [(float) $s->lat, (float) $s->lng] : [(float) $trip->dropoff_lat, (float) $trip->dropoff_lng],
            default => null,
        };
        if (! $target) {
            return null;
        }
        if ($trip->eta_at && $trip->eta_at->diffInSeconds(now()) < 30) {
            return TripPresenter::eta($trip);
        }
        try {
            // close enough: no need to ask the maps service
            $eta = Geo::distance($lat, $lng, ...$target) < 80 ? 0 : $this->maps->route([[$lat, $lng], $target])['duration_s'];
        } catch (MapsException) {
            return TripPresenter::eta($trip);
        }
        $trip->update(['eta_s' => $eta, 'eta_at' => now()]);

        return $eta;
    }

    /** Chat between rider and driver while the trip is on. */
    public function message(Trip $trip, User $from, string $body): TripMessage
    {
        if (! in_array($from->id, [$trip->rider_id, $trip->driver_id], true)
            || ! in_array($trip->status, [Trip::DRIVER_ASSIGNED, Trip::DRIVER_ARRIVED, Trip::IN_PROGRESS], true)) {
            throw ValidationException::withMessages(['body' => 'Messages can be sent only during a trip. / Ujumbe unatumwa wakati wa safari tu.']);
        }
        $message = $trip->messages()->create(['from_user_id' => $from->id, 'body' => Str::limit(trim($body), 500)]);
        Realtime::send(new TripMessageSent($message));

        [$to, $app] = $from->id === $trip->rider_id ? [$trip->driver, 'driver'] : [$trip->rider, 'rider'];
        $this->push->send($to, $app, ['en' => $from->name, 'sw' => $from->name], ['en' => $message->body, 'sw' => $message->body],
            ['type' => 'message', 'trip_id' => (string) $trip->id]);

        return $message;
    }

    /** @param list<array{lat: float, lng: float}> $points */
    private function route(array $points): array
    {
        try {
            return $this->maps->route(array_map(fn ($p) => [(float) $p['lat'], (float) $p['lng']], $points));
        } catch (MapsException) {
            throw ValidationException::withMessages(['route' => 'Could not find a route. Try again. / Imeshindikana kupata njia. Jaribu tena.']);
        }
    }

    public function accept(TripOffer $offer, User $driver): Trip
    {
        $trip = DB::transaction(function () use ($offer, $driver) {
            $offer = TripOffer::whereKey($offer->id)->lockForUpdate()->first();
            $trip = Trip::whereKey($offer->trip_id)->lockForUpdate()->first();

            if ($offer->driver_id !== $driver->id || $offer->status !== 'sent' || $offer->expires_at->isPast() || $trip->status !== Trip::SEARCHING) {
                throw ValidationException::withMessages(['offer' => 'This request is no longer available. / Ombi hili halipo tena.']);
            }

            $offer->update(['status' => 'accepted', 'responded_at' => now()]);
            $trip->update([
                'status' => Trip::DRIVER_ASSIGNED,
                'driver_id' => $driver->id,
                'vehicle_id' => $driver->driverProfile->currentVehicle?->id,
                'assigned_at' => now(),
            ]);

            return $trip;
        });

        $this->dispatch->countAnswer($driver->id, true);
        $profile = $driver->driverProfile;
        if ($profile->last_lat !== null) {
            $this->updateEta($trip, (float) $profile->last_lat, (float) $profile->last_lng);
        }
        $this->changed($trip, ['en' => 'Driver on the way', 'sw' => 'Dereva yuko njiani'],
            ['en' => "{$driver->name} is coming to pick you up.", 'sw' => "{$driver->name} anakuja kukuchukua."]);

        return $trip;
    }

    public function decline(TripOffer $offer, User $driver): void
    {
        $declined = DB::transaction(function () use ($offer, $driver) {
            $offer = TripOffer::whereKey($offer->id)->lockForUpdate()->first();
            if ($offer->driver_id !== $driver->id || $offer->status !== 'sent') {
                return false;
            }
            $offer->update(['status' => 'declined', 'responded_at' => now()]);

            return true;
        });

        if ($declined) {
            $this->dispatch->countAnswer($driver->id, false);
            $this->dispatch->next($offer->trip);
        }
    }

    public function arrived(Trip $trip, User $driver): Trip
    {
        $trip = $this->move($trip, $driver, [Trip::DRIVER_ASSIGNED], Trip::DRIVER_ARRIVED, ['arrived_at' => now()]);
        $this->changed($trip, ['en' => 'Your driver is here', 'sw' => 'Dereva wako amefika'],
            ['en' => 'Please meet your driver at the pickup point.', 'sw' => 'Tafadhali mfuate dereva mahali pa kuchukuliwa.']);

        return $trip;
    }

    public function start(Trip $trip, User $driver): Trip
    {
        $trip = $this->move($trip, $driver, [Trip::DRIVER_ARRIVED], Trip::IN_PROGRESS, ['started_at' => now(), 'eta_s' => null, 'eta_at' => null]);
        $profile = $driver->driverProfile;
        if ($profile->last_lat !== null) {
            $this->updateEta($trip, (float) $profile->last_lat, (float) $profile->last_lng); // now: to the next stop / destination
        }
        $this->changed($trip);

        return $trip;
    }

    /**
     * End of the ride. The rider pays the upfront price (as on Bolt), plus
     * any cancellation fee still owed from before. With cash the driver keeps
     * it all and now owes Oppah the commission (and that old fee).
     */
    public function complete(Trip $trip, User $driver): Trip
    {
        $trip = DB::transaction(function () use ($trip, $driver) {
            $trip = $this->locked($trip, $driver, [Trip::IN_PROGRESS]);
            $fare = $trip->estimated_fare;
            $pct = (float) ($trip->zone?->fareRules()->where('vehicle_category_id', $trip->vehicle_category_id)->value('commission_pct') ?? 15);
            $commission = (int) round($fare * $pct / 100);

            $trip->update([
                'status' => Trip::COMPLETED,
                'completed_at' => now(),
                'final_fare' => $fare,
                'commission' => $commission,
                'distance_m' => $trip->estimated_distance_m,
                'duration_s' => (int) $trip->started_at->diffInSeconds(now()),
                'payment_status' => $trip->payment_method === 'cash' ? 'paid_cash' : 'pending',
            ]);

            $profile = $driver->driverProfile;
            $profile->increment('trips_count');
            $riderProfile = $trip->rider->riderProfile ?? $trip->rider->riderProfile()->create();
            $riderProfile->increment('trips_count');

            if ($trip->payment_method === 'cash') {
                $this->ledger->driver($profile, 'commission', -$commission, ['trip' => $trip]);
                $owed = max(0, -$riderProfile->fresh()->balance);
                if ($owed > 0) {
                    $trip->update(['previous_fees' => $owed]);
                    $this->ledger->rider($riderProfile, 'fee_paid', $owed, ['trip' => $trip, 'note' => 'Paid in cash to the driver']);
                    $this->ledger->driver($profile, 'fee_collected', -$owed, ['trip' => $trip]);
                }
            }

            return $trip;
        });
        $this->warnAboutDebt($driver->driverProfile->fresh(), $driver);

        $km = number_format($trip->distance_m / 1000, 1);
        $this->sms->send($trip->rider->phone, "Oppah Ride {$trip->code}: {$trip->pickup_address} - {$trip->dropoff_address}, {$km} km, "
            .'TZS '.number_format($trip->final_fare + $trip->previous_fees)." taslimu. Asante kwa kusafiri nasi!");
        $pay = number_format($trip->final_fare + $trip->previous_fees);
        $this->changed($trip, ['en' => 'You have arrived', 'sw' => 'Umefika'],
            ['en' => "Please pay TZS {$pay} and rate your driver.", 'sw' => "Tafadhali lipa TZS {$pay} na umpe dereva nyota."]);

        return $trip;
    }

    /**
     * Rider cancels: allowed until the ride starts; after the driver has
     * arrived the city's cancellation fee applies. Driver cancels: the trip
     * goes back to searching for another driver.
     */
    public function cancel(Trip $trip, User $by, ?string $reason = null): Trip
    {
        $isDriver = $trip->driver_id === $by->id;

        $result = DB::transaction(function () use ($trip, $by, $reason, $isDriver) {
            $trip = Trip::whereKey($trip->id)->lockForUpdate()->first();

            if ($isDriver) {
                if (! in_array($trip->status, [Trip::DRIVER_ASSIGNED, Trip::DRIVER_ARRIVED], true)) {
                    throw ValidationException::withMessages(['trip' => 'This trip cannot be cancelled now. / Safari hii haiwezi kughairiwa sasa.']);
                }
                $trip->offers()->where('driver_id', $by->id)->where('status', 'accepted')->update(['status' => 'cancelled']);
                $trip->update(['status' => Trip::SEARCHING, 'driver_id' => null, 'vehicle_id' => null, 'assigned_at' => null, 'arrived_at' => null, 'eta_s' => null, 'eta_at' => null]);

                return [$trip, 'driver'];
            }

            if ($trip->rider_id !== $by->id || ! in_array($trip->status, [Trip::REQUESTED, Trip::SEARCHING, Trip::DRIVER_ASSIGNED, Trip::DRIVER_ARRIVED], true)) {
                throw ValidationException::withMessages(['trip' => 'This trip cannot be cancelled now. / Safari hii haiwezi kughairiwa sasa.']);
            }
            $fee = $trip->status === Trip::DRIVER_ARRIVED
                ? (int) ($trip->zone?->fareRules()->where('vehicle_category_id', $trip->vehicle_category_id)->value('cancellation_fee') ?? 0)
                : 0;
            $trip->update([
                'status' => Trip::CANCELLED, 'cancelled_at' => now(), 'cancelled_by' => 'rider',
                'cancel_reason' => $reason ? Str::limit($reason, 250) : null, 'cancellation_fee' => $fee,
            ]);
            if ($fee > 0 && $trip->driver) {
                // The driver who waited earns it; the rider pays it in cash on the next trip.
                $this->ledger->driver($trip->driver->driverProfile, 'cancellation_fee', $fee, ['trip' => $trip]);
                $riderProfile = $by->riderProfile ?? $by->riderProfile()->create();
                $this->ledger->rider($riderProfile, 'cancellation_fee', -$fee, ['trip' => $trip]);
            }
            $open = $trip->offers()->where('status', 'sent')->get();
            $trip->offers()->where('status', 'sent')->update(['status' => 'cancelled', 'responded_at' => now()]);

            return [$trip, 'rider', $open];
        });

        [$trip, $who] = $result;
        if ($who === 'driver') {
            $this->changed($trip, ['en' => 'Finding you another driver', 'sw' => 'Tunakutafutia dereva mwingine'],
                ['en' => 'Your driver cancelled. We are looking for another one.', 'sw' => 'Dereva wako ameghairi. Tunakutafutia mwingine.']);
            // the driver who left is still on the channel: tell them it is over for them
            Realtime::send(new \App\Events\DriverLeftTrip($trip->id, $by->id));
            $this->dispatch->next($trip);
        } else {
            foreach ($result[2] as $offer) {
                Realtime::send(new OfferClosed($offer->fresh()));
            }
            $this->changed($trip, $trip->driver_id ? ['en' => 'Trip cancelled', 'sw' => 'Safari imeghairiwa'] : null,
                ['en' => 'The rider cancelled the trip.', 'sw' => 'Abiria ameghairi safari.'], notifyDriver: true);
        }

        return $trip;
    }

    /** Support/operations stop a trip from the admin portal (no fee). */
    public function cancelByAdmin(Trip $trip, string $reason): Trip
    {
        $open = DB::transaction(function () use (&$trip, $reason) {
            $trip = Trip::whereKey($trip->id)->lockForUpdate()->first();
            if (! in_array($trip->status, Trip::ACTIVE, true)) {
                throw ValidationException::withMessages(['trip' => 'This trip has already ended.']);
            }
            $trip->update(['status' => Trip::CANCELLED, 'cancelled_at' => now(), 'cancelled_by' => 'admin', 'cancel_reason' => Str::limit($reason, 250)]);
            $open = $trip->offers()->where('status', 'sent')->get();
            $trip->offers()->where('status', 'sent')->update(['status' => 'cancelled', 'responded_at' => now()]);

            return $open;
        });

        foreach ($open as $offer) {
            Realtime::send(new OfferClosed($offer->fresh()));
        }
        $body = ['en' => 'Oppah Ride support cancelled this trip.', 'sw' => 'Huduma kwa wateja ya Oppah Ride imeghairi safari hii.'];
        $this->changed($trip, ['en' => 'Trip cancelled', 'sw' => 'Safari imeghairiwa'], $body);
        if ($trip->driver) {
            $this->push->send($trip->driver, 'driver', ['en' => 'Trip cancelled', 'sw' => 'Safari imeghairiwa'], $body, ['type' => 'trip', 'trip_id' => (string) $trip->id]);
        }

        return $trip;
    }

    /** Push the driver when the commission debt gets close to (or reaches) the limit. */
    private function warnAboutDebt(\App\Models\DriverProfile $profile, User $driver): void
    {
        $debt = -$profile->balance;
        $limit = Ledger::debtLimit();
        if ($debt < config('ride.finance.warn_at')) {
            return;
        }
        $owe = number_format($debt);
        [$title, $body] = $debt >= $limit
            ? [['en' => 'Pay your commission', 'sw' => 'Lipa kamisheni'],
                ['en' => "You owe Oppah TZS {$owe}. You will get no new trips until you pay.", 'sw' => "Unadaiwa TZS {$owe}. Hutapata safari mpya hadi ulipe."]]
            : [['en' => 'Commission owed', 'sw' => 'Deni la kamisheni'],
                ['en' => "You owe Oppah TZS {$owe}. Please pay soon.", 'sw' => "Unadaiwa TZS {$owe}. Tafadhali lipa mapema."]];
        $this->push->send($driver, 'driver', $title, $body, ['type' => 'debt']);
    }

    /** Stars (and a tip note) after a completed trip, from either side. */
    public function rate(Trip $trip, User $from, int $stars, ?string $comment = null, int $tip = 0): void
    {
        if ($trip->status !== Trip::COMPLETED || ! in_array($from->id, [$trip->rider_id, $trip->driver_id], true)) {
            throw ValidationException::withMessages(['trip' => 'You can rate only after a completed trip. / Unaweza kutoa nyota baada ya safari kukamilika tu.']);
        }
        $toId = $from->id === $trip->rider_id ? $trip->driver_id : $trip->rider_id;

        DB::transaction(function () use ($trip, $from, $toId, $stars, $comment, $tip) {
            Rating::updateOrCreate(['trip_id' => $trip->id, 'from_user_id' => $from->id], [
                'to_user_id' => $toId, 'stars' => $stars, 'comment' => $comment ? Str::limit($comment, 250) : null, 'tip' => $tip,
            ]);
            // Average of the last 100 ratings received.
            $avg = Rating::where('to_user_id', $toId)->latest('id')->limit(100)->pluck('stars')->avg();
            $profile = $toId === $trip->driver_id ? $trip->driver->driverProfile() : $trip->rider->riderProfile();
            $profile->update(['rating' => round($avg, 2)]);
        });
    }

    // ---------------------------------------------------------------------

    private function move(Trip $trip, User $driver, array $from, string $to, array $extra): Trip
    {
        return DB::transaction(function () use ($trip, $driver, $from, $to, $extra) {
            $trip = $this->locked($trip, $driver, $from);
            $trip->update(['status' => $to] + $extra);

            return $trip;
        });
    }

    private function locked(Trip $trip, User $driver, array $allowed): Trip
    {
        $trip = Trip::whereKey($trip->id)->lockForUpdate()->first();
        if ($trip->driver_id !== $driver->id || ! in_array($trip->status, $allowed, true)) {
            throw ValidationException::withMessages(['trip' => 'This step is not possible now. / Hatua hii haiwezekani sasa.']);
        }

        return $trip;
    }

    /** Tell both apps (WebSocket) and the rider (push, when there is something to say). */
    private function changed(Trip $trip, ?array $title = null, ?array $body = null, bool $notifyDriver = false): void
    {
        Realtime::send(new TripChanged($trip));
        if ($title && $body) {
            $who = $notifyDriver && $trip->driver ? [$trip->driver, 'driver'] : [$trip->rider, 'rider'];
            $this->push->send($who[0], $who[1], $title, $body, ['type' => 'trip', 'trip_id' => (string) $trip->id, 'status' => $trip->status]);
        }
    }

    private function code(): string
    {
        do {
            $code = 'OR'.strtoupper(Str::random(6));
        } while (Trip::where('code', $code)->exists());

        return $code;
    }
}
