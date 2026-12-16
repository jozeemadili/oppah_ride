<?php

namespace App\Services;

use App\Models\DriverProfile;
use App\Models\LedgerEntry;
use App\Models\RiderProfile;
use App\Models\Trip;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Money between Oppah and its drivers and riders. With cash, the rider pays
 * the driver; the driver then owes Oppah its commission. The profile's
 * balance is a running total of these rows (negative = owes Oppah).
 */
class Ledger
{
    public const DRIVER_TYPES = [
        'commission' => 'Commission',
        'payment' => 'Payment to Oppah',
        'payout' => 'Paid to driver',
        'cancellation_fee' => 'Cancellation fee earned',
        'fee_collected' => 'Rider fee collected',
        'adjustment' => 'Adjustment',
    ];

    public const METHODS = [
        'cash_office' => 'Cash at the office',
        'mpesa' => 'M-Pesa',
        'mixx' => 'Mixx by Yas',
        'airtel' => 'Airtel Money',
        'halopesa' => 'HaloPesa',
        'bank' => 'Bank',
    ];

    public function driver(DriverProfile $profile, string $type, int $amount, array $extra = []): LedgerEntry
    {
        return $this->post($profile, 'driver', $type, $amount, $extra);
    }

    public function rider(RiderProfile $profile, string $type, int $amount, array $extra = []): LedgerEntry
    {
        return $this->post($profile, 'rider', $type, $amount, $extra);
    }

    /** Debt above which a driver gets no more trips until they pay. */
    public static function debtLimit(): int
    {
        return (int) config('ride.finance.debt_limit');
    }

    public static function blocked(DriverProfile $profile): bool
    {
        return $profile->balance <= -self::debtLimit();
    }

    private function post(DriverProfile|RiderProfile $profile, string $account, string $type, int $amount, array $extra): LedgerEntry
    {
        return DB::transaction(function () use ($profile, $account, $type, $amount, $extra) {
            $fresh = $profile::whereKey($profile->id)->lockForUpdate()->first();
            $balance = $fresh->balance + $amount;
            $fresh->update(['balance' => $balance]);
            $profile->balance = $balance;

            return LedgerEntry::create([
                'user_id' => $fresh->user_id,
                'account' => $account,
                'type' => $type,
                'amount' => $amount,
                'balance_after' => $balance,
                'trip_id' => ($extra['trip'] ?? null) instanceof Trip ? $extra['trip']->id : ($extra['trip'] ?? null),
                'method' => $extra['method'] ?? null,
                'reference' => $extra['reference'] ?? null,
                'note' => $extra['note'] ?? null,
                'recorded_by' => ($extra['by'] ?? null) instanceof User ? $extra['by']->id : null,
                'created_at' => now(),
            ]);
        });
    }
}
