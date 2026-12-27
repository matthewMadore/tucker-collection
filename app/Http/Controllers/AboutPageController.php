<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\AuditAction;
use App\Http\Requests\UpdateAboutPageRequest;
use App\Models\SitePage;
use App\Services\AuditLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The public About page, and the admins' editor for its text.
 */
final class AboutPageController extends Controller
{
    public function show(): Response
    {
        $page = SitePage::about();

        return Inertia::render('gallery/About', [
            'heading' => $page->heading,
            'paragraphs' => $page->paragraphs(),
            'caption' => $page->caption,
        ]);
    }

    public function edit(): Response
    {
        $page = SitePage::about();

        return Inertia::render('about/Edit', [
            'heading' => $page->heading,
            'body' => $page->body,
            'caption' => $page->caption,
            'updatedAt' => $page->updated_at?->toIso8601String(),
        ]);
    }

    public function update(UpdateAboutPageRequest $request, AuditLog $audit): RedirectResponse
    {
        $page = SitePage::about();
        $before = self::audited($page);

        $page->update([
            'heading' => $request->string('heading')->trim()->value(),
            'body' => $request->string('body')->trim()->value(),
            'caption' => $request->string('caption')->trim()->value(),
        ]);

        $changes = AuditLog::differences($before, self::audited($page));
        if ($changes !== []) {
            $audit->record(AuditAction::PageEdited, $page, 'the About page', $changes);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('About page saved.')]);

        return redirect()->route('about.edit');
    }

    /**
     * The text as the audit trail shows it, long text shortened.
     *
     * @return array<string, string|null>
     */
    private static function audited(SitePage $page): array
    {
        return [
            'heading' => $page->heading,
            'text' => Str::limit($page->body, 300),
            'caption' => $page->caption === '' ? null : $page->caption,
        ];
    }
}
