<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Enums\AuditAction;
use App\Models\User;
use App\Services\AuditLog;
use Illuminate\Auth\Events\PasswordReset;

/**
 * Records the account event in the audit trail (Activity page).
 */
final readonly class RecordPasswordReset
{
    public function __construct(private AuditLog $audit) {}

    public function handle(PasswordReset $event): void
    {
        if ($event->user instanceof User) {
            $this->audit->recordBy($event->user, AuditAction::PasswordReset, $event->user, $event->user->name);
        }
    }
}
