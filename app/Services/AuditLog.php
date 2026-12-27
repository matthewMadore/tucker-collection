<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\AuditAction;
use App\Models\AuditEntry;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use LogicException;

/**
 * Records admin changes in the audit trail (audit_entries): who, what,
 * which record, what changed, from where, and when.
 *
 * Called by the controllers after a change succeeds, so it records what
 * the admin meant ("ranked Owl #2"), not every column the change touched.
 * Never pass passwords, tokens or other secrets in $changes.
 */
final readonly class AuditLog
{
    public function __construct(private Request $request) {}

    /**
     * @param  string  $label  how the subject reads on the Activity page (a piece's name)
     * @param  array<string, array{0: string|null, 1: string|null}>  $changes  field => [before, after]
     */
    public function record(AuditAction $action, Model $subject, string $label, array $changes = []): void
    {
        $admin = $this->request->user();

        if (! $admin instanceof User) {
            throw new LogicException('Admin changes are recorded for a logged-in user.');
        }

        $this->recordBy($admin, $action, $subject, $label, $changes);
    }

    /**
     * Record an action by a given admin, for account events that happen
     * when nobody is logged in yet (a password reset) or any more (logout).
     *
     * @param  array<string, array{0: string|null, 1: string|null}>  $changes  field => [before, after]
     */
    public function recordBy(User $admin, AuditAction $action, Model $subject, string $label, array $changes = []): void
    {
        $subjectId = $subject->getKey();

        AuditEntry::create([
            'user_id' => $admin->id,
            'user_name' => $admin->name,
            'action' => $action,
            'subject_type' => class_basename($subject),
            'subject_id' => is_int($subjectId) ? $subjectId : 0,
            'subject_label' => $label,
            'changes' => $changes,
            'ip_address' => $this->request->ip(),
            'created_at' => now(),
        ]);
    }

    /**
     * Only the fields whose display text differs, as field => [before, after].
     *
     * @param  array<string, string|null>  $before
     * @param  array<string, string|null>  $after
     * @return array<string, array{0: string|null, 1: string|null}>
     */
    public static function differences(array $before, array $after): array
    {
        $changes = [];

        foreach ($after as $field => $value) {
            $old = $before[$field] ?? null;

            if ($old !== $value) {
                $changes[$field] = [$old, $value];
            }
        }

        return $changes;
    }
}
