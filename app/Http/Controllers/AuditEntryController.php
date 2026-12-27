<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\AuditEntry;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The Activity page: the admin audit trail, newest first. Read only.
 */
final class AuditEntryController extends Controller
{
    public function index(): Response
    {
        $entries = AuditEntry::query()
            ->latest('created_at')
            ->orderByDesc('id')
            ->paginate(50)
            ->through(fn (AuditEntry $entry): array => [
                'id' => $entry->id,
                'who' => $entry->user_name,
                'did' => $entry->action->label(),
                // Account events are about the admin themself ("Gina logged in").
                'subject' => $entry->subject_type === 'User' ? null : $entry->subject_label,
                // Links to the piece's page while it still exists.
                'art_piece_id' => $entry->subject_type === 'ArtPiece' ? $entry->subject_id : null,
                'changes' => collect($entry->changes)
                    ->map(fn (array $change, string $field): array => ['field' => $field, 'before' => $change[0], 'after' => $change[1]])
                    ->values()
                    ->all(),
                'ip_address' => $entry->ip_address,
                'at' => $entry->created_at->toIso8601String(),
            ]);

        return Inertia::render('activity/Index', ['entries' => $entries]);
    }
}
