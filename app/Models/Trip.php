<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Trip extends Model
{
    /** Trip states, in the order a normal trip goes through them. */
    public const REQUESTED = 'requested';
    public const SEARCHING = 'searching';
    public const DRIVER_ASSIGNED = 'driver_assigned';
    public const DRIVER_ARRIVED = 'driver_arrived';
    public const IN_PROGRESS = 'in_progress';
    public const COMPLETED = 'completed';
    public const CANCELLED = 'cancelled';
    public const NO_DRIVER_FOUND = 'no_driver_found';

    /** States in which the trip is still going on. */
    public const ACTIVE = [self::REQUESTED, self::SEARCHING, self::DRIVER_ASSIGNED, self::DRIVER_ARRIVED, self::IN_PROGRESS];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'scheduled_at' => 'datetime',
            'assigned_at' => 'datetime',
            'arrived_at' => 'datetime',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'surge_multiplier' => 'decimal:2',
            'route_polyline' => 'array',
            'fare_breakdown' => 'array',
            'eta_at' => 'datetime',
        ];
    }

    public function rider(): BelongsTo { return $this->belongsTo(User::class, 'rider_id'); }
    public function driver(): BelongsTo { return $this->belongsTo(User::class, 'driver_id'); }
    public function vehicle(): BelongsTo { return $this->belongsTo(Vehicle::class); }
    public function category(): BelongsTo { return $this->belongsTo(VehicleCategory::class, 'vehicle_category_id'); }
    public function zone(): BelongsTo { return $this->belongsTo(Zone::class); }
    public function stops(): HasMany { return $this->hasMany(TripStop::class)->orderBy('position'); }
    public function offers(): HasMany { return $this->hasMany(TripOffer::class); }
    public function ratings(): HasMany { return $this->hasMany(Rating::class); }
    public function locations(): HasMany { return $this->hasMany(TripLocation::class); }
    public function messages(): HasMany { return $this->hasMany(TripMessage::class); }

    /** Stops not reached yet, in order. */
    public function nextStop(): ?TripStop { return $this->stops()->whereNull('reached_at')->first(); }

    public function scopeActive($query) { return $query->whereIn('status', self::ACTIVE); }
}
