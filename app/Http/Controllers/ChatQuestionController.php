<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\ChatQuestion;
use Inertia\Inertia;
use Inertia\Response;

/**
 * What visitors asked the chat (kept 90 days), newest first, so the store
 * can turn common questions into FAQ answers.
 */
final class ChatQuestionController extends Controller
{
    public function index(): Response
    {
        $questions = ChatQuestion::query()
            ->with('artPiece:id,name')
            ->latest('created_at')
            ->orderByDesc('id')
            ->paginate(50)
            ->through(fn (ChatQuestion $question): array => [
                'id' => $question->id,
                'question' => $question->question,
                'answer' => $question->answer,
                'source' => $question->source->value,
                'piece' => $question->artPiece?->name,
                'at' => $question->created_at->toIso8601String(),
            ]);

        return Inertia::render('chat-questions/Index', [
            'questions' => $questions,
            'keepDays' => ChatQuestion::KEEP_DAYS,
        ]);
    }
}
