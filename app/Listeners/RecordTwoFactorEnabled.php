<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Enums\AuditAction;
use App\Services\AuditLog;
use Laravel\Fortify\Events\TwoFactorAuthenticationEnabled;

/**
 * Records the account event in the audit trail (Activity page).
 */
final readonly class RecordTwoFactorEnabled
{
    public function __construct(private AuditLog $audit) {}

    public function handle(TwoFactorAuthenticationEnabled $event): void
    {
        $this->audit->recordBy($event->user, AuditAction::TwoFactorEnabled, $event->user, $event->user->name);
    }
}
