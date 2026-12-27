<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Enums\AuditAction;
use App\Models\User;
use App\Services\AuditLog;
use Illuminate\Auth\Events\Login;

/**
 * Records the account event in the audit trail (Activity page).
 */
final readonly class RecordLogin
{
    public function __construct(private AuditLog $audit) {}

    public function handle(Login $event): void
    {
        if ($event->user instanceof User) {
            $this->audit->recordBy($event->user, AuditAction::LoggedIn, $event->user, $event->user->name);
        }
    }
}
