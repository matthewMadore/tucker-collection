<?php

declare(strict_types=1);

namespace App\Listeners;

use Illuminate\Auth\Events\Lockout;
use Illuminate\Support\Facades\Log;

/**
 * Logs when too many failed logins lock an address out (the login rate
 * limit): a stronger sign of password guessing than one failure.
 */
final class LogLockout
{
    public function handle(Lockout $event): void
    {
        Log::warning('Login locked out after too many attempts.', [
            'email' => LogFailedLogin::mask($event->request->string('email')->value()),
            'ip' => $event->request->ip(),
        ]);
    }
}
