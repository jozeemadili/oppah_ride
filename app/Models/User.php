<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

/**
 * Everyone who uses Oppah Ride. Riders and drivers sign in to the apps with
 * their phone (OTP); admins sign in to the portal with email and password.
 */
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    public const RIDER = 'rider';
    public const DRIVER = 'driver';
    public const SUPER_ADMIN = 'super_admin';
    public const OPERATIONS = 'operations';
    public const FINANCE = 'finance';
    public const SUPPORT = 'support';

    public const ADMIN_ROLES = [self::SUPER_ADMIN, self::OPERATIONS, self::FINANCE, self::SUPPORT];

    protected $fillable = ['name', 'phone', 'email', 'role', 'status', 'photo', 'locale', 'password'];

    /** Same as the column defaults, so a new model knows them before it is reloaded. */
    protected $attributes = ['role' => self::RIDER, 'status' => 'active', 'locale' => 'sw'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function isAdmin(): bool
    {
        return in_array($this->role, self::ADMIN_ROLES, true);
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    public function riderProfile(): HasOne { return $this->hasOne(RiderProfile::class); }
    public function driverProfile(): HasOne { return $this->hasOne(DriverProfile::class); }
    public function tripsAsRider(): HasMany { return $this->hasMany(Trip::class, 'rider_id'); }
    public function tripsAsDriver(): HasMany { return $this->hasMany(Trip::class, 'driver_id'); }
    public function devices(): HasMany { return $this->hasMany(Device::class); }
    public function savedPlaces(): HasMany { return $this->hasMany(SavedPlace::class); }
}
