<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Enums\AuditAction;
use App\Services\AuditLog;
use Laravel\Fortify\Events\TwoFactorAuthenticationDisabled;

/**
 * Records the account event in the audit trail (Activity page).
 */
final readonly class RecordTwoFactorDisabled
{
    public function __construct(private AuditLog $audit) {}

    public function handle(TwoFactorAuthenticationDisabled $event): void
    {
        $this->audit->recordBy($event->user, AuditAction::TwoFactorDisabled, $event->user, $event->user->name);
    }
}
