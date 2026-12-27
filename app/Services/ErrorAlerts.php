<?php

declare(strict_types=1);

namespace App\Services;

use App\Mail\ErrorAlert;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Throwable;

/**
 * Emails the shop's owners when the site hits an unexpected error, so a
 * problem doesn't sit unread in a log file.
 *
 * Only errors Laravel reports reach here (not 404s, validation errors or
 * logged-out visitors). One email per kind of error per hour, so a broken
 * page can't flood the inbox. The page's query string is left out: signed
 * order links carry their signature there.
 */
final class ErrorAlerts
{
    public const int PER_HOUR = 1;

    public function send(Throwable $error): void
    {
        $key = 'error-alert:'.hash('xxh128', $error::class.'|'.$error->getFile().':'.$error->getLine());

        if (RateLimiter::tooManyAttempts($key, self::PER_HOUR)) {
            return;
        }

        RateLimiter::hit($key, 3600);

        try {
            Mail::to(User::all())->sendNow(new ErrorAlert(
                errorType: class_basename($error),
                errorMessage: Str::limit($error->getMessage(), 300),
                where: $this->where(),
                logFile: 'laravel-'.now()->toDateString().'.log',
            ));
        } catch (Throwable $mailError) {
            // Never let the alert itself break the error page, or loop.
            Log::warning('Could not send the error alert email.', ['error' => $mailError->getMessage()]);
        }
    }

    /**
     * The page (method and path, no query string) or the console command.
     */
    private function where(): string
    {
        $request = request();

        // Only a page request has a route; a scheduled job or command doesn't.
        if ($request->route() === null) {
            return 'a scheduled job or command';
        }

        return $request->method().' /'.ltrim($request->path(), '/');
    }
}
