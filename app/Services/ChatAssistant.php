<?php

declare(strict_types=1);

namespace App\Services;

use Anthropic\Core\Exceptions\APIConnectionException;
use Anthropic\Core\Exceptions\APIException;
use Anthropic\Core\Exceptions\InternalServerException;
use Anthropic\Core\Exceptions\RateLimitException;
use App\Contracts\ChatModel;
use App\Data\ChatAnswer;
use App\Enums\ChatAnswerSource;
use App\Gateways\ChatModelReply;
use App\Models\ArtPiece;
use App\Models\ChatAiCall;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Log;

/**
 * Answers a chat question the cheapest way that works:
 *
 * 1. The store's FAQ (free, no AI), with an offer to filter the gallery
 *    when the question names a series or character.
 * 2. A question naming a series or character the gallery has: "Yes! We
 *    have 4 ... pieces. Want me to show them?" (free, no AI).
 * 3. The AI, with only the store's public information, while this
 *    month's AI spending is under the budget. Not for bots.
 * 4. Otherwise, the store: the chat offers to send them the question.
 *
 * Every AI call is recorded with its tokens and cost (chat_ai_calls), and
 * the budget is checked against those before each call.
 */
final readonly class ChatAssistant
{
    public function __construct(
        private FaqMatcher $faq,
        private GalleryFilterMatcher $filters,
        private ChatModel $model,
        private ChatStoreInfo $storeInfo,
    ) {}

    public function answer(string $question, ?ArtPiece $piece, bool $fromBot): ChatAnswer
    {
        $entry = $this->faq->match($question);
        $filter = $this->filters->match($question);

        if ($entry !== null) {
            return new ChatAnswer(ChatAnswerSource::Faq, $entry->answer, $entry->question, $entry->id, $filter);
        }

        if ($filter !== null) {
            return new ChatAnswer(ChatAnswerSource::Filter, $filter->question(), filter: $filter);
        }

        if ($fromBot || ChatAiCall::spentThisMonth() >= Config::float('chat.monthly_budget_dollars')) {
            return ChatAnswer::fromStore();
        }

        $reply = $this->ask($question, $piece);
        $answered = $reply->text !== null && ! str_contains($reply->text, ChatStoreInfo::HANDOFF);

        if ($reply->usedTokens()) {
            $this->record($reply, $answered);
        }

        return $answered ? new ChatAnswer(ChatAnswerSource::Ai, $reply->text) : ChatAnswer::fromStore();
    }

    private function ask(string $question, ?ArtPiece $piece): ChatModelReply
    {
        try {
            return $this->model->reply(
                $this->storeInfo->instructions(),
                $this->storeInfo->storeInfo(),
                $this->storeInfo->question($question, $piece),
            );
        } catch (RateLimitException|InternalServerException|APIConnectionException $exception) {
            // Busy, overloaded or unreachable: passes on its own, so no alert.
            Log::warning('Chat AI unavailable; offered the store instead.', ['error' => class_basename($exception)]);
        } catch (APIException $exception) {
            // Anything else (a bad key, a bad request) needs fixing: alert.
            report($exception);
        }

        return new ChatModelReply(null);
    }

    private function record(ChatModelReply $reply, bool $answered): void
    {
        $prices = [
            Config::float('chat.prices.input'),
            Config::float('chat.prices.output'),
            Config::float('chat.prices.cache_write'),
            Config::float('chat.prices.cache_read'),
        ];

        // Dollars per million tokens is millionths of a dollar per token.
        $cost = $reply->inputTokens * $prices[0]
            + $reply->outputTokens * $prices[1]
            + $reply->cacheWriteTokens * $prices[2]
            + $reply->cacheReadTokens * $prices[3];

        ChatAiCall::create([
            'input_tokens' => $reply->inputTokens,
            'output_tokens' => $reply->outputTokens,
            'cache_write_tokens' => $reply->cacheWriteTokens,
            'cache_read_tokens' => $reply->cacheReadTokens,
            'cost_microdollars' => (int) ceil($cost),
            'answered' => $answered,
            'created_at' => now(),
        ]);
    }
}
