<?php

namespace App\Services\Push;

use App\Models\Device;
use App\Models\User;

/**
 * Push a message to every phone a user is signed in on in one app. Texts are
 * given in both languages; each user gets theirs. Dead tokens are removed.
 */
class Notifier
{
    public function __construct(private Fcm $fcm) {}

    /** @param array{en: string, sw: string} $title @param array{en: string, sw: string} $body */
    public function send(User $user, string $app, array $title, array $body, array $data = []): void
    {
        if (! $this->fcm->enabled()) {
            return;
        }
        $lang = $user->locale === 'en' ? 'en' : 'sw';

        Device::where('user_id', $user->id)->where('app', $app)->get()->each(function (Device $device) use ($title, $body, $data, $lang) {
            $result = $this->fcm->send($device->token, $title[$lang], $body[$lang], $data);
            if ($result === Fcm::GONE) {
                $device->delete();
            } elseif ($result === Fcm::SENT) {
                $device->update(['last_used_at' => now()]);
            }
        });
    }
}
