<?php

declare(strict_types=1);

namespace App\Services;

use App\Data\GalleryFilterOffer;
use App\Models\ArtPiece;
use App\Models\Character;
use App\Models\Series;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Finds the series or character a chat question names, among those the
 * gallery has pieces for, so the chat can offer to filter to it.
 *
 * A name matches when the question contains it written together ("sponge
 * bob" and "spongebob" both contain spongebob), or its first word as a
 * whole word ("bart", "Bart's"), or that first word written together
 * when it's long enough not to turn up inside other words ("squidward").
 * A leading "The" is ignored ("simpsons"). Series are checked before
 * characters, longer names before shorter ones.
 */
final readonly class GalleryFilterMatcher
{
    /** A first word this long is matched even inside run-together text. */
    private const int LONG_WORD = 7;

    /** A first word shorter than this is too common to match on its own ("mr", "bob"). */
    private const int MIN_WORD = 4;

    public function match(string $question): ?GalleryFilterOffer
    {
        $words = $this->words($question);
        $together = implode('', $words);

        $series = Series::whereIn('id', ArtPiece::inGallery()->select('series_id'))->get()
            ->sortByDesc(fn (Series $series): int => mb_strlen($series->name))
            ->first(fn (Series $series): bool => $this->names($series->name, $words, $together));

        if ($series !== null) {
            return new GalleryFilterOffer(
                $series->name,
                false,
                ArtPiece::inGallery()->where('series_id', $series->id)->count(),
                route('home', ['series' => $series->slug], absolute: false),
                $series->slug,
            );
        }

        $character = Character::whereIn('id', DB::table('art_piece_character')
            ->whereIn('art_piece_id', ArtPiece::inGallery()->select('id'))
            ->select('character_id'))
            ->get()
            ->sortByDesc(fn (Character $character): int => mb_strlen($character->name))
            ->first(fn (Character $character): bool => $this->names($character->name, $words, $together));

        if ($character === null) {
            return null;
        }

        return new GalleryFilterOffer(
            $character->name,
            true,
            ArtPiece::inGallery()->whereRelation('characters', 'characters.id', $character->id)->count(),
            route('home', ['character' => $character->slug], absolute: false),
            "character:{$character->slug}",
        );
    }

    /**
     * Whether the question names this series or character.
     *
     * @param  list<string>  $words  the question's words
     * @param  string  $together  the question's words run together
     */
    private function names(string $name, array $words, string $together): bool
    {
        $nameWords = $this->words($name);

        if (($nameWords[0] ?? null) === 'the') {
            array_shift($nameWords);
        }

        $first = $nameWords[0] ?? '';
        $whole = implode('', $nameWords);

        return ($whole !== '' && str_contains($together, $whole))
            || (mb_strlen($first) >= self::MIN_WORD && in_array($first, $words, true))
            || (mb_strlen($first) >= self::LONG_WORD && str_contains($together, $first));
    }

    /**
     * Lowercase words, letters and digits only ("Bart's" is bart, s).
     *
     * @return list<string>
     */
    private function words(string $text): array
    {
        $words = preg_split('/[^a-z0-9]+/', Str::lower(Str::ascii($text)));

        return array_values(array_filter($words === false ? [] : $words, filled(...)));
    }
}
