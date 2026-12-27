<?php

declare(strict_types=1);

namespace App\Data;

/**
 * The chat's offer to filter the gallery to a series or character the
 * visitor asked about. Built by the app from its own data (never by the
 * AI), so the link can only ever be one of the gallery's own filters.
 */
final readonly class GalleryFilterOffer
{
    /**
     * @param  string  $name  "SpongeBob SquarePants", "Patrick Star"
     * @param  bool  $isCharacter  a character (pieces they're in), or a series
     * @param  int  $count  gallery pieces it shows
     * @param  string  $url  the filtered gallery, e.g. /?series=spongebob-squarepants
     * @param  string  $analyticsFilter  how the Stats page names it: the series slug, or character:<slug>
     */
    public function __construct(
        public string $name,
        public bool $isCharacter,
        public int $count,
        public string $url,
        public string $analyticsFilter,
    ) {}

    /**
     * "Yes! We have 4 SpongeBob SquarePants pieces. Want me to show them?"
     */
    public function question(): string
    {
        $pieces = $this->count === 1 ? 'piece' : 'pieces';
        $them = $this->count === 1 ? 'it' : 'them';

        return $this->isCharacter
            ? "Yes! We have {$this->count} {$pieces} with {$this->name}. Want me to show {$them}?"
            : "Yes! We have {$this->count} {$this->name} {$pieces}. Want me to show {$them}?";
    }

    public function buttonLabel(): string
    {
        return $this->isCharacter ? "Show pieces with {$this->name}" : "Show {$this->name} pieces";
    }
}
