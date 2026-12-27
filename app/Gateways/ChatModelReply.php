<?php

declare(strict_types=1);

namespace App\Gateways;

/**
 * What a chat model said, and the tokens it used (for the budget).
 */
final readonly class ChatModelReply
{
    /**
     * @param  ?string  $text  null when there's nothing to show (declined, failed, or no model)
     */
    public function __construct(
        public ?string $text,
        public int $inputTokens = 0,
        public int $outputTokens = 0,
        public int $cacheWriteTokens = 0,
        public int $cacheReadTokens = 0,
    ) {}

    /**
     * Whether a model was actually called (and so cost something).
     */
    public function usedTokens(): bool
    {
        return $this->inputTokens + $this->outputTokens + $this->cacheWriteTokens + $this->cacheReadTokens > 0;
    }
}
