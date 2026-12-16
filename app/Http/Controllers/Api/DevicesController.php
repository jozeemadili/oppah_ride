<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Device;
use Illuminate\Http\Request;

/** Firebase tokens of the phones a user is signed in on. */
class DevicesController extends Controller
{
    public function register(Request $request)
    {
        $data = $request->validate([
            'fcm_token' => ['required', 'string', 'max:500'],
            'platform' => ['nullable', 'in:android,ios'],
            'lang' => ['nullable', 'in:sw,en'],
        ]);
        $app = $request->user()->tokenCan('driver') ? 'driver' : 'rider';

        // A token belongs to one phone: if someone else signed in on it, it is now this user's.
        Device::updateOrCreate(['app' => $app, 'token' => $data['fcm_token']], [
            'user_id' => $request->user()->id,
            'platform' => $data['platform'] ?? 'android',
            'last_used_at' => now(),
        ]);
        if (! empty($data['lang'])) {
            $request->user()->update(['locale' => $data['lang']]);
        }

        return ['ok' => true];
    }

    public function unregister(Request $request)
    {
        $data = $request->validate(['fcm_token' => ['required', 'string', 'max:500']]);
        Device::where('user_id', $request->user()->id)->where('token', $data['fcm_token'])->delete();

        return ['ok' => true];
    }
}
