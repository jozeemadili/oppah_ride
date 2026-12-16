<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DriverProfile;
use App\Models\RiderProfile;
use App\Models\User;
use App\Services\AppProfile;
use App\Services\OtpService;
use App\Services\Phone;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Phone sign-in for both apps: ask for an SMS code, send it back, get a
 * token. The token only works in the app it was made for (ability rider / driver).
 */
class AuthController extends Controller
{
    public function __construct(private OtpService $otp) {}

    public function requestOtp(Request $request)
    {
        $data = $request->validate(['phone' => ['required', 'string', 'max:20'], 'app' => ['required', 'in:rider,driver']]);
        $phone = $this->phone($data['phone']);

        $existing = User::where('phone', $phone)->first();
        if ($existing && ! $existing->isActive()) {
            throw ValidationException::withMessages(['phone' => 'This number is blocked. Contact support. / Namba hii imezuiwa. Wasiliana na huduma kwa wateja.']);
        }

        return ['ok' => true, 'phone' => $phone, 'resend_after' => $this->otp->send($phone)];
    }

    public function verifyOtp(Request $request)
    {
        $data = $request->validate([
            'phone' => ['required', 'string', 'max:20'],
            'code' => ['required', 'digits:'.config('ride.otp.length')],
            'app' => ['required', 'in:rider,driver'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);
        $phone = $this->phone($data['phone']);
        $this->otp->verify($phone, $data['code']);

        $user = DB::transaction(function () use ($phone, $data) {
            $user = User::firstOrCreate(['phone' => $phone], ['name' => '', 'role' => $data['app'] === 'driver' ? User::DRIVER : User::RIDER]);

            if ($data['app'] === 'rider') {
                RiderProfile::firstOrCreate(['user_id' => $user->id], ['referral_code' => strtoupper(Str::random(8))]);
            } else {
                DriverProfile::firstOrCreate(['user_id' => $user->id], ['status' => 'incomplete']);
            }

            return $user;
        });

        if (! $user->isActive() || $user->isAdmin()) {
            throw ValidationException::withMessages(['phone' => 'This number cannot use the app. / Namba hii haiwezi kutumia programu.']);
        }

        $token = $user->createToken($data['device_name'] ?? "{$data['app']} app", [$data['app']])->plainTextToken;

        return ['token' => $token] + AppProfile::for($user, $data['app']);
    }

    public function me(Request $request)
    {
        return AppProfile::for($request->user(), $this->app($request));
    }

    public function updateProfile(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:3', 'max:100'],
            'email' => ['nullable', 'email', 'max:150', 'unique:users,email,'.$request->user()->id],
            'locale' => ['nullable', 'in:sw,en'],
        ]);
        $request->user()->update(array_filter($data, fn ($v) => $v !== null));

        return AppProfile::for($request->user()->fresh(), $this->app($request));
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return ['ok' => true];
    }

    private function phone(string $input): string
    {
        return Phone::normalize($input) ?? throw ValidationException::withMessages([
            'phone' => 'Enter a valid Tanzanian mobile number. / Weka namba sahihi ya simu ya Tanzania.',
        ]);
    }

    private function app(Request $request): string
    {
        return $request->user()->tokenCan('driver') ? 'driver' : 'rider';
    }
}
