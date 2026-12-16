<?php

namespace Tests\Support;

use App\Services\Sms;

/** Keeps sent SMS in memory so tests can read the code. */
class FakeSms extends Sms
{
    public array $sent = [];

    public function send(string $phone, string $message): bool
    {
        $this->sent[] = compact('phone', 'message');

        return true;
    }

    public function lastCode(): ?string
    {
        $last = end($this->sent);

        return $last && preg_match('/\b(\d{6})\b/', $last['message'], $m) ? $m[1] : null;
    }
}
