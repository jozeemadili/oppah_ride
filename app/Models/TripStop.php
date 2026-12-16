<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TripStop extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'reached_at' => 'datetime',
        ];
    }

    public function trip(): BelongsTo { return $this->belongsTo(Trip::class); }
}
