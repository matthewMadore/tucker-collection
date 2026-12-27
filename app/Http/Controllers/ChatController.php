<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\AskChatRequest;
use App\Models\ArtPiece;
use App\Models\ChatQuestion;
use App\Services\ChatAssistant;
use App\Services\PersonalDataMask;
use App\Services\UserAgentClassifier;
use Illuminate\Http\JsonResponse;

/**
 * The site's chat: the store's FAQ first, then the AI (within a monthly
 * budget), and otherwise an offer to send the question to the store
 * (answer null). Visitors' questions are kept for the store (masked, for
 * 90 days); bots' aren't.
 */
final class ChatController extends Controller
{
    public function __invoke(AskChatRequest $request, ChatAssistant $assistant, UserAgentClassifier $agents, PersonalDataMask $mask): JsonResponse
    {
        $question = $request->string('question')->value();
        $isBot = $agents->isBot((string) $request->userAgent());
        $piece = $request->filled('piece')
            ? ArtPiece::visibleToPublic()->find($request->integer('piece'))
            : null;

        $answer = $assistant->answer($question, $piece, $isBot);

        if (! $isBot) {
            ChatQuestion::create([
                'question' => $mask->mask($question),
                'answer' => $answer->text,
                'source' => $answer->source,
                'faq_entry_id' => $answer->faqEntryId,
                'art_piece_id' => $piece?->id,
                'created_at' => now(),
            ]);
        }

        return response()->json([
            'answer' => $answer->text,
            'source' => $answer->source->value,
            'matched_question' => $answer->matchedQuestion,
            'filter' => $answer->filter === null ? null : [
                'label' => $answer->filter->buttonLabel(),
                'url' => $answer->filter->url,
                'analytics' => $answer->filter->analyticsFilter,
            ],
        ]);
    }
}
