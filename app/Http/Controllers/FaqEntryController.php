<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\AuditAction;
use App\Http\Requests\SaveFaqEntryRequest;
use App\Models\FaqEntry;
use App\Services\AuditLog;
use App\Services\FaqMatcher;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The admins' page for the chat's answer bank: write, publish and try
 * the answers.
 */
final class FaqEntryController extends Controller
{
    /**
     * Drafts first (they need answers), then published, by question.
     * ?try=... shows which published answer that question would get.
     */
    public function index(Request $request, FaqMatcher $matcher): Response
    {
        $tried = $request->string('try')->trim()->value();
        $match = $tried === '' ? null : $matcher->match($tried);

        return Inertia::render('faq/Index', [
            'entries' => FaqEntry::query()
                ->orderBy('is_published')
                ->orderBy('question')
                ->get()
                ->map(fn (FaqEntry $entry): array => [
                    'id' => $entry->id,
                    'question' => $entry->question,
                    'answer' => $entry->answer,
                    'is_published' => $entry->is_published,
                ])
                ->all(),
            'tried' => $tried === '' ? null : [
                'question' => $tried,
                'match' => $match === null ? null : ['id' => $match->id, 'question' => $match->question, 'answer' => $match->answer],
            ],
        ]);
    }

    /**
     * ?question= and ?answer= start the form (from "Save as FAQ" on the
     * chat questions page).
     */
    public function create(Request $request): Response
    {
        return Inertia::render('faq/Form', [
            'entry' => null,
            'prefill' => [
                'question' => Str::limit($request->string('question')->trim()->value(), 200, ''),
                'answer' => Str::limit($request->string('answer')->trim()->value(), 2000, ''),
            ],
        ]);
    }

    public function store(SaveFaqEntryRequest $request, AuditLog $audit): RedirectResponse
    {
        $entry = FaqEntry::create($this->fields($request));

        $audit->record(AuditAction::FaqAdded, $entry, self::label($entry), AuditLog::differences([], self::audited($entry)));
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Answer added.')]);

        return redirect()->route('faq.index');
    }

    public function edit(FaqEntry $faqEntry): Response
    {
        return Inertia::render('faq/Form', [
            'prefill' => null,
            'entry' => [
                'id' => $faqEntry->id,
                'question' => $faqEntry->question,
                'answer' => $faqEntry->answer,
                'keywords' => $faqEntry->keywords,
                'is_published' => $faqEntry->is_published,
            ],
        ]);
    }

    public function update(SaveFaqEntryRequest $request, FaqEntry $faqEntry, AuditLog $audit): RedirectResponse
    {
        $before = self::audited($faqEntry);
        $faqEntry->update($this->fields($request));

        $changes = AuditLog::differences($before, self::audited($faqEntry));
        if ($changes !== []) {
            $audit->record(AuditAction::FaqEdited, $faqEntry, self::label($faqEntry), $changes);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Answer saved.')]);

        return redirect()->route('faq.index');
    }

    public function destroy(FaqEntry $faqEntry, AuditLog $audit): RedirectResponse
    {
        $audit->record(AuditAction::FaqDeleted, $faqEntry, self::label($faqEntry));
        $faqEntry->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Answer deleted.')]);

        return redirect()->route('faq.index');
    }

    /**
     * @return array{question: string, answer: string, keywords: string, is_published: bool}
     */
    private function fields(SaveFaqEntryRequest $request): array
    {
        return [
            'question' => $request->string('question')->trim()->value(),
            'answer' => $request->string('answer')->trim()->value(),
            'keywords' => $request->string('keywords')->trim()->value(),
            'is_published' => $request->boolean('is_published'),
        ];
    }

    private static function label(FaqEntry $entry): string
    {
        return 'the answer to "'.$entry->question.'"';
    }

    /**
     * The entry as the audit trail shows it, long text shortened.
     *
     * @return array<string, string|null>
     */
    private static function audited(FaqEntry $entry): array
    {
        return [
            'question' => $entry->question,
            'answer' => $entry->answer === '' ? null : Str::limit($entry->answer, 300),
            'keywords' => $entry->keywords === '' ? null : $entry->keywords,
            'published' => $entry->is_published ? 'Yes' : 'No',
        ];
    }
}
