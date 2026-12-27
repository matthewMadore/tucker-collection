<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\AskChatRequest;
use App\Services\FaqMatcher;
use Illuminate\Http\JsonResponse;

/**
 * The site's chat. Answers come only from the store's published FAQ
 * answers (no AI yet); a question none of them answers gets null, and the
 * chat offers to send it to the store instead.
 */
final class ChatController extends Controller
{
    public function __invoke(AskChatRequest $request, FaqMatcher $matcher): JsonResponse
    {
        $entry = $matcher->match($request->string('question')->value());

        return response()->json([
            'answer' => $entry?->answer,
            'matched_question' => $entry?->question,
        ]);
    }
}
