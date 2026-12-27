<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\AskChatRequest;
use App\Models\ArtPiece;
use App\Services\ChatAssistant;
use App\Services\UserAgentClassifier;
use Illuminate\Http\JsonResponse;

/**
 * The site's chat: the store's FAQ first, then the AI (within a monthly
 * budget), and otherwise an offer to send the question to the store
 * (answer null).
 */
final class ChatController extends Controller
{
    public function __invoke(AskChatRequest $request, ChatAssistant $assistant, UserAgentClassifier $agents): JsonResponse
    {
        $piece = $request->filled('piece')
            ? ArtPiece::visibleToPublic()->find($request->integer('piece'))
            : null;

        $answer = $assistant->answer(
            $request->string('question')->value(),
            $piece,
            $agents->isBot((string) $request->userAgent()),
        );

        return response()->json([
            'answer' => $answer->text,
            'source' => $answer->source->value,
            'matched_question' => $answer->matchedQuestion,
        ]);
    }
}
