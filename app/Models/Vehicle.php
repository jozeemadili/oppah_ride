<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Vehicle extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'is_current' => 'boolean',
        ];
    }

    public function driver(): BelongsTo { return $this->belongsTo(DriverProfile::class, 'driver_profile_id'); }
    public function category(): BelongsTo { return $this->belongsTo(VehicleCategory::class, 'vehicle_category_id'); }
}
