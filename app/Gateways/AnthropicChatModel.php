<?php

declare(strict_types=1);

namespace App\Gateways;

use Anthropic\Client;
use Anthropic\Messages\TextBlock;
use App\Contracts\ChatModel;

/**
 * The chat's AI step on Claude (Anthropic's API).
 *
 * The instructions and the store's information go first, marked for
 * caching (they're the same for every visitor until the catalog changes,
 * so repeat calls read them at a fraction of the price); the visitor's
 * question goes last, as the user's message. Low effort and a short
 * reply limit: it's a chat about a shop, not an essay.
 */
final readonly class AnthropicChatModel implements ChatModel
{
    private const int MAX_TOKENS = 1024;

    public function __construct(private Client $client, private string $model) {}

    public function reply(string $instructions, string $storeInfo, string $question): ChatModelReply
    {
        $message = $this->client->messages->create(
            maxTokens: self::MAX_TOKENS,
            model: $this->model,
            system: [
                ['type' => 'text', 'text' => $instructions],
                ['type' => 'text', 'text' => $storeInfo, 'cacheControl' => ['type' => 'ephemeral']],
            ],
            messages: [['role' => 'user', 'content' => $question]],
            outputConfig: ['effort' => 'low'],
        );

        $text = '';
        foreach ($message->content as $block) {
            if ($block instanceof TextBlock) {
                $text .= $block->text;
            }
        }

        // A declined request (refusal) shows nothing; the chat offers the store.
        $usable = $message->stopReason !== 'refusal' && trim($text) !== '';

        return new ChatModelReply(
            $usable ? trim($text) : null,
            $message->usage->inputTokens,
            $message->usage->outputTokens,
            $message->usage->cacheCreationInputTokens ?? 0,
            $message->usage->cacheReadInputTokens ?? 0,
        );
    }
}
