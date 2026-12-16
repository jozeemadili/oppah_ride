<?php

namespace App\Services;

use App\Models\DriverProfile;
use App\Models\User;
use App\Services\Push\Notifier;
use Illuminate\Support\Facades\DB;

/** Admin decisions on a driver application; the driver hears by push and SMS. */
class DriverReview
{
    public function __construct(private Notifier $push, private Sms $sms) {}

    public function approve(DriverProfile $driver, User $admin): void
    {
        DB::transaction(function () use ($driver, $admin) {
            $driver->update(['status' => 'approved', 'rejection_reason' => null, 'approved_by' => $admin->id, 'approved_at' => now()]);
            $driver->documents()->update(['status' => 'approved', 'reviewed_by' => $admin->id, 'reviewed_at' => now()]);
            $driver->vehicles()->where('is_current', true)->update(['status' => 'approved']);
        });

        $this->tell($driver,
            ['en' => 'You are approved!', 'sw' => 'Umekubaliwa!'],
            ['en' => 'Welcome to Oppah Ride. Go online to start receiving trips.', 'sw' => 'Karibu Oppah Ride. Washa "online" uanze kupokea safari.'],
            'approved');
    }

    /** @param array<string, string> $documentNotes document type => what is wrong with it */
    public function reject(DriverProfile $driver, User $admin, string $reason, array $documentNotes = []): void
    {
        DB::transaction(function () use ($driver, $admin, $reason, $documentNotes) {
            $driver->update(['status' => 'rejected', 'rejection_reason' => $reason]);
            foreach ($driver->documents as $document) {
                $note = $documentNotes[$document->type] ?? null;
                $document->update([
                    'status' => $note ? 'rejected' : 'approved',
                    'notes' => $note,
                    'reviewed_by' => $admin->id,
                    'reviewed_at' => now(),
                ]);
            }
        });

        $this->tell($driver,
            ['en' => 'Your application needs changes', 'sw' => 'Maombi yako yanahitaji marekebisho'],
            ['en' => $reason, 'sw' => $reason],
            'rejected');
    }

    public function suspend(DriverProfile $driver, string $reason): void
    {
        $driver->update(['status' => 'suspended', 'rejection_reason' => $reason, 'is_online' => false]);
        $this->tell($driver,
            ['en' => 'Your account is suspended', 'sw' => 'Akaunti yako imesimamishwa'],
            ['en' => $reason, 'sw' => $reason],
            'suspended');
    }

    private function tell(DriverProfile $driver, array $title, array $body, string $status): void
    {
        $user = $driver->user;
        $this->push->send($user, 'driver', $title, $body, ['type' => 'driver_status', 'status' => $status]);
        $this->sms->send($user->phone, "Oppah Ride: {$title['sw']}. {$body['sw']}");
    }
}
