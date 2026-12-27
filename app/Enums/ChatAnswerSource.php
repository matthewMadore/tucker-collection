<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Where a chat answer came from.
 */
enum ChatAnswerSource: string
{
    /** One of the store's published FAQ answers. */
    case Faq = 'faq';

    /** An offer to filter the gallery to the series or character asked about. */
    case Filter = 'filter';

    /** The AI, from the store's public information. */
    case Ai = 'ai';

    /** No answer: the chat offers to send the question to the store. */
    case Store = 'store';
}
