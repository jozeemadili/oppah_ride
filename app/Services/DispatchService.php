<?php

namespace App\Services;

use App\Events\OfferClosed;
use App\Events\TripChanged;
use App\Events\TripOffered;
use App\Jobs\ExpireTripOffer;
use App\Jobs\RetryDispatch;
use App\Models\DriverProfile;
use App\Models\Trip;
use App\Models\TripOffer;
use App\Services\Push\Notifier;
use Illuminate\Support\Facades\DB;

/**
 * Finds a driver for a searching trip: offer it to the nearest free driver
 * of the right type, one at a time, for a few seconds each; widen the
 * search when nobody is near; give up after a while.
 */
class DispatchService
{
    public function __construct(private DriverLocator $locator, private Notifier $push) {}

    public function next(Trip $trip): void
    {
        $cfg = config('ride.dispatch');

        $offer = DB::transaction(function () use ($trip, $cfg) {
            $trip = Trip::whereKey($trip->id)->lockForUpdate()->first();
            if ($trip->status !== Trip::SEARCHING) {
                return null;
            }
            // Someone is already looking at it.
            if ($trip->offers()->where('status', 'sent')->where('expires_at', '>', now())->exists()) {
                return 'busy';
            }

            $tooLong = $trip->created_at->diffInSeconds(now()) >= $cfg['give_up_after_seconds'];
            if ($tooLong || $trip->offers()->count() >= $cfg['max_offers']) {
                $trip->update(['status' => Trip::NO_DRIVER_FOUND, 'cancelled_at' => now(), 'cancelled_by' => 'system']);

                return false;
            }

            $tried = $trip->offers()->pluck('driver_id')->all();
            foreach ($cfg['search_radius_km'] as $radius) {
                $found = $this->locator->nearby((float) $trip->pickup_lat, (float) $trip->pickup_lng, $trip->vehicle_category_id, $radius, $tried)->first();
                if ($found) {
                    return TripOffer::create([
                        'trip_id' => $trip->id,
                        'driver_id' => $found['driver']->user_id,
                        'distance_m' => (int) round($found['distance_m']),
                        'expires_at' => now()->addSeconds($cfg['offer_seconds']),
                    ]);
                }
            }

            return null;
        });

        if ($offer === 'busy') {
            return; // its expiry runs next() again
        }

        if ($offer === false) {
            $trip->refresh();
            Realtime::send(new TripChanged($trip));
            $this->push->send($trip->rider, 'rider',
                ['en' => 'No driver found', 'sw' => 'Hakuna dereva aliyepatikana'],
                ['en' => 'All drivers nearby are busy. Please try again.', 'sw' => 'Madereva wote wa karibu wana kazi. Tafadhali jaribu tena.'],
                ['type' => 'trip', 'trip_id' => (string) $trip->id]);

            return;
        }

        if ($offer === null) {
            // Nobody free now: look again shortly.
            // (A sync queue cannot wait: the apps' polling calls tick() instead.)
            if ($trip->fresh()->status === Trip::SEARCHING && config('queue.default') !== 'sync') {
                RetryDispatch::dispatch($trip->id)->delay(now()->addSeconds(5));
            }

            return;
        }

        Realtime::send(new TripOffered($offer));
        $this->push->send($offer->driver, 'driver',
            ['en' => 'New trip request', 'sw' => 'Ombi jipya la safari'],
            ['en' => "Pickup: {$trip->pickup_address}", 'sw' => "Kuchukua: {$trip->pickup_address}"],
            ['type' => 'offer', 'offer_id' => (string) $offer->id, 'trip_id' => (string) $trip->id]);
        if (config('queue.default') !== 'sync') {
            ExpireTripOffer::dispatch($offer->id)->delay($offer->expires_at->copy()->addSecond());
        }
    }

    /** The driver let the time run out. */
    public function expire(int $offerId): void
    {
        $offer = TripOffer::find($offerId);
        if (! $offer || $offer->status !== 'sent' || $offer->expires_at->isFuture()) {
            return;
        }
        $offer->update(['status' => 'expired', 'responded_at' => now()]);
        $this->countAnswer($offer->driver_id, false);
        Realtime::send(new OfferClosed($offer));
        $this->next($offer->trip);
    }

    /**
     * Safety net when the queue worker is slow or down: expire overdue
     * offers and keep the search going. Called when apps ask for the trip.
     */
    public function tick(Trip $trip): void
    {
        if ($trip->status !== Trip::SEARCHING) {
            return;
        }
        $overdue = $trip->offers()->where('status', 'sent')->where('expires_at', '<', now()->subSeconds(3))->pluck('id');
        foreach ($overdue as $id) {
            $this->expire($id);
        }
        if ($overdue->isEmpty() && ! $trip->offers()->where('status', 'sent')->exists()) {
            $this->next($trip);
        }
    }

    /** Acceptance rate: a rolling average weighted toward recent answers. */
    public function countAnswer(int $driverUserId, bool $accepted): void
    {
        $profile = DriverProfile::where('user_id', $driverUserId)->first();
        if ($profile) {
            $profile->update(['acceptance_rate' => round($profile->acceptance_rate * 0.9 + ($accepted ? 10 : 0), 2)]);
        }
    }
}
