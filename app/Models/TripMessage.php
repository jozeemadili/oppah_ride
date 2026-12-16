<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TripMessage extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['read_at' => 'datetime'];
    }

    public function trip(): BelongsTo { return $this->belongsTo(Trip::class); }
    public function sender(): BelongsTo { return $this->belongsTo(User::class, 'from_user_id'); }
}
