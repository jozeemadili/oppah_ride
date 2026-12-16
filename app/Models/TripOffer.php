<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TripOffer extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'responded_at' => 'datetime',
        ];
    }

    public function trip(): BelongsTo { return $this->belongsTo(Trip::class); }
    public function driver(): BelongsTo { return $this->belongsTo(User::class, 'driver_id'); }
}
