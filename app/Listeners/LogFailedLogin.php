<?php

declare(strict_types=1);

namespace App\Listeners;

use Illuminate\Auth\Events\Failed;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Logs a failed login as a warning: a run of these is how password
 * guessing shows up. Never the password; the email is masked
 *
 * (ma***@example.com), enough to tell which account was tried.
 */
final readonly class LogFailedLogin
{
    public function __construct(private Request $request) {}

    public function handle(Failed $event): void
    {
        $email = $event->credentials['email'] ?? '';

        Log::warning('Failed login.', [
            'email' => self::mask(is_string($email) ? $email : ''),
            'account_exists' => $event->user !== null,
            'ip' => $this->request->ip(),
        ]);
    }

    /**
     * The first two characters of the name and the whole domain.
     */
    public static function mask(string $email): string
    {
        [$name, $domain] = array_pad(explode('@', $email, 2), 2, '');

        return Str::limit($name, 2, '').'***@'.$domain;
    }
}
