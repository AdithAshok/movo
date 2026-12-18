<?php

namespace App\Domain\Identity\Listeners;

use App\Domain\Identity\Models\LoginEvent;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Laravel\Fortify\Fortify;

class RecordLoginEvent
{
    public function handle(Login|Failed|Logout|Lockout $event): void
    {
        $request = request();

        LoginEvent::create([
            'user_id' => $event instanceof Lockout ? null : $event->user?->getAuthIdentifier(),
            'event' => match (true) {
                $event instanceof Login => 'login',
                $event instanceof Failed => 'failed',
                $event instanceof Logout => 'logout',
                default => 'lockout',
            },
            'identifier' => $event instanceof Failed || $event instanceof Lockout
                ? mb_substr((string) $request->input(Fortify::username()), 0, 255)
                : null,
            'ip_address' => $request->ip(),
            'user_agent' => mb_substr((string) $request->userAgent(), 0, 255),
        ]);
    }
}
