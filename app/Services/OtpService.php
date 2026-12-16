<?php

namespace App\Services;

use App\Models\OtpCode;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/** One-time SMS codes for phone sign-in. Codes are stored hashed. */
class OtpService
{
    public function __construct(private Sms $sms) {}

    /** Send a new code. Returns seconds until another may be asked for. */
    public function send(string $phone): int
    {
        $cfg = config('ride.otp');

        $last = OtpCode::where('phone', $phone)->latest('id')->first();
        if ($last && $last->created_at->diffInSeconds(now()) < $cfg['resend_after_seconds']) {
            $wait = $cfg['resend_after_seconds'] - (int) $last->created_at->diffInSeconds(now());
            throw ValidationException::withMessages([
                'phone' => "Wait {$wait} seconds before asking for a new code. / Subiri sekunde {$wait} kabla ya kuomba namba mpya.",
            ]);
        }
        $test = self::testCode();
        if (! $test && OtpCode::where('phone', $phone)->where('created_at', '>', now()->subHour())->count() >= $cfg['max_per_hour']) {
            throw ValidationException::withMessages([
                'phone' => 'Too many codes for this number. Try again in an hour. / Umeomba namba nyingi mno. Jaribu tena baada ya saa moja.',
            ]);
        }

        $code = $test ?? str_pad((string) random_int(0, 10 ** $cfg['length'] - 1), $cfg['length'], '0', STR_PAD_LEFT);

        // Only the newest code works.
        OtpCode::where('phone', $phone)->whereNull('used_at')->update(['used_at' => now()]);
        OtpCode::create([
            'phone' => $phone,
            'code_hash' => Hash::make($code),
            'expires_at' => now()->addMinutes($cfg['ttl_minutes']),
        ]);

        if (! $test) {
            $this->sms->send($phone, "Namba yako ya Oppah Ride ni {$code}. Usimpe mtu yeyote. / Your Oppah Ride code is {$code}.");
        }

        return $cfg['resend_after_seconds'];
    }

    /** The fixed testing code (OTP_TEST_CODE), when it is set and has the right number of digits. */
    public static function testCode(): ?string
    {
        $code = (string) config('ride.otp.test_code');

        return preg_match('/^\d{'.config('ride.otp.length').'}$/', $code) ? $code : null;
    }

    /** Check a code; throws with a message the app can show when it is wrong. */
    public function verify(string $phone, string $code): void
    {
        $otp = OtpCode::where('phone', $phone)->whereNull('used_at')->latest('id')->first();

        if (! $otp || $otp->expires_at->isPast()) {
            throw ValidationException::withMessages(['code' => 'The code has expired. Ask for a new one. / Namba imeisha muda. Omba nyingine.']);
        }

        if (! Hash::check($code, $otp->code_hash)) {
            $otp->increment('attempts');
            if ($otp->attempts >= config('ride.otp.max_attempts')) {
                $otp->update(['used_at' => now()]);
                throw ValidationException::withMessages(['code' => 'Too many wrong codes. Ask for a new one. / Umekosea mara nyingi. Omba namba mpya.']);
            }
            throw ValidationException::withMessages(['code' => 'Wrong code. / Namba si sahihi.']);
        }

        $otp->update(['used_at' => now()]);
    }
}
