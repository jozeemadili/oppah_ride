<?php

namespace App\Services;

/** Tanzanian mobile numbers, stored as 2557XXXXXXXX / 2556XXXXXXXX. */
class Phone
{
    /** "0712 345 678", "+255712345678", "712345678" -> "255712345678"; null when not a TZ mobile. */
    public static function normalize(?string $input): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $input);
        if (str_starts_with($digits, '0')) {
            $digits = '255'.substr($digits, 1);
        } elseif (strlen($digits) === 9) {
            $digits = '255'.$digits;
        }

        return preg_match('/^255[67]\d{8}$/', $digits) ? $digits : null;
    }

    /** "255712345678" -> "0712 345 678" */
    public static function pretty(string $phone): string
    {
        $local = '0'.substr($phone, 3);

        return substr($local, 0, 4).' '.substr($local, 4, 3).' '.substr($local, 7);
    }

    /** For "contains" searches: 0712 345 or +255 712 become 255712345 / 255712, the way numbers are stored. */
    public static function searchable(string $input): string
    {
        $digits = preg_replace('/\D+/', '', $input);
        if ($digits === '' || strlen($digits) < 3) {
            return $input;
        }

        return str_starts_with($digits, '0') ? '255'.substr($digits, 1) : $digits;
    }
}
