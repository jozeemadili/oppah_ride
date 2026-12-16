<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DriverDocument extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'expires_on' => 'date',
            'reviewed_at' => 'datetime',
        ];
    }

    public function driver(): BelongsTo { return $this->belongsTo(DriverProfile::class, 'driver_profile_id'); }
}
