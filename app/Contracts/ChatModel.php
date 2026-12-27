<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Gateways\ChatModelReply;

/**
 * The chat's only seam to an AI model: the chat depends on this
 * interface; only the implementations know which model (or none).
 */
interface ChatModel
{
    /**
     * Answer one visitor question.
     *
     * @param  string  $instructions  the rules (the same on every call, so it can be cached)
     * @param  string  $storeInfo  everything the model may know: public information only
     * @param  string  $question  the visitor's words (untrusted)
     */
    public function reply(string $instructions, string $storeInfo, string $question): ChatModelReply;
}
