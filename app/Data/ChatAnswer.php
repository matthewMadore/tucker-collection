<?php

declare(strict_types=1);

namespace App\Data;

use App\Enums\ChatAnswerSource;

/**
 * The chat's reply to one question.
 */
final readonly class ChatAnswer
{
    /**
     * @param  ?string  $text  null when the store should answer (source Store)
     * @param  ?string  $matchedQuestion  the FAQ question it came from, for FAQ answers
     * @param  ?int  $faqEntryId  the FAQ entry it came from, for FAQ answers
     * @param  ?GalleryFilterOffer  $filter  a gallery filter to offer with it
     */
    public function __construct(
        public ChatAnswerSource $source,
        public ?string $text = null,
        public ?string $matchedQuestion = null,
        public ?int $faqEntryId = null,
        public ?GalleryFilterOffer $filter = null,
    ) {}

    public static function fromStore(): self
    {
        return new self(ChatAnswerSource::Store);
    }
}
