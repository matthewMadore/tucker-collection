<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Enums\AuditAction;
use App\Models\User;
use App\Services\AuditLog;
use Illuminate\Auth\Events\Logout;

/**
 * Records the account event in the audit trail (Activity page).
 */
final readonly class RecordLogout
{
    public function __construct(private AuditLog $audit) {}

    public function handle(Logout $event): void
    {
        if ($event->user instanceof User) {
            $this->audit->recordBy($event->user, AuditAction::LoggedOut, $event->user, $event->user->name);
        }
    }
}
