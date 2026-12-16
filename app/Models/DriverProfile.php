<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class DriverProfile extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'is_online' => 'boolean',
            'last_seen_at' => 'datetime',
            'approved_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo { return $this->belongsTo(User::class); }
    public function vehicles(): HasMany { return $this->hasMany(Vehicle::class); }
    public function documents(): HasMany { return $this->hasMany(DriverDocument::class); }
    public function zone(): BelongsTo { return $this->belongsTo(Zone::class); }

    public function currentVehicle(): HasOne
    {
        return $this->hasOne(Vehicle::class)->where('is_current', true);
    }
}
