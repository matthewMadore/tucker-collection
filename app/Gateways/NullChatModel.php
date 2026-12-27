<?php

declare(strict_types=1);

namespace App\Gateways;

use App\Contracts\ChatModel;

/**
 * No AI (no API key set, e.g. on a laptop): every question the FAQ
 * doesn't answer goes to the store. Never calls anything, costs nothing.
 */
final class NullChatModel implements ChatModel
{
    public function reply(string $instructions, string $storeInfo, string $question): ChatModelReply
    {
        return new ChatModelReply(null);
    }
}
