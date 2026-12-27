<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AuditAction;
use Carbon\CarbonImmutable;
use Database\Factories\AuditEntryFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * One admin change: who did what, to which record, and when. Written by
 * App\Services\AuditLog and never edited afterwards.
 *
 * @property int $id
 * @property ?int $user_id
 * @property string $user_name
 * @property AuditAction $action
 * @property string $subject_type
 * @property int $subject_id
 * @property string $subject_label
 * @property array<string, array{0: string|null, 1: string|null}> $changes
 * @property ?string $ip_address
 * @property CarbonImmutable $created_at
 */
final class AuditEntry extends Model
{
    /** @use HasFactory<AuditEntryFactory> */
    use HasFactory;

    public $timestamps = false;

    protected $fillable = [
        'user_id', 'user_name', 'action', 'subject_type', 'subject_id',
        'subject_label', 'changes', 'ip_address', 'created_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'action' => AuditAction::class,
            'changes' => 'array',
            'created_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    protected static function booted(): void
    {
        // An audit trail that can be edited isn't one.
        self::updating(fn () => throw new LogicException('Audit entries are never edited.'));
    }
}
