<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\FaqEntry;
use Illuminate\Support\Facades\DB;
use UnexpectedValueException;

/**
 * Finds the approved FAQ entry that answers a visitor's question, without
 * AI: the chat's first, free step.
 *
 * Postgres turns the question into stemmed words ("Do you ship to
 * Canada?" becomes ship, canada) and drops common words ("do", "you",
 * "to"); FILLER drops words that never decide the topic. Each entry is
 * scored by the share of those words its question and keywords contain,
 * and the best wins if it covers more than half of them. A question about
 * two things ("Do you ship to Canada, and is the Bob one available?")
 * covers half at most, so it's left for the next step rather than
 * answered halfway.
 *
 * Ties (a lone "shipping?" is in several questions) go to the entry whose
 * own question the visitor's words cover most, so the general "How much
 * is shipping?" beats "Do you ship internationally?". A tie on that too
 * is ambiguous, so it's left for the next step rather than guessed.
 */
final readonly class FaqMatcher
{
    /** Longer questions are cut to this (it's a chat box, not an essay). */
    public const int MAX_QUESTION_LENGTH = 500;

    /** Words that say nothing about which question is being asked. */
    private const array FILLER = [
        'hi', 'hello', 'hey', 'thanks', 'thank', 'please', 'much', 'want', 'get', 'take', 'whats',
        'know', 'tell', 'wondering', 'question', 'ask', 'piece', 'art',
        'artwork', 'item', 'one', 'would', 'could', 'also', 'just', 'really',
    ];

    /** The share of the question's words an entry must cover (more than this). */
    private const float MIN_COVERAGE = 0.5;

    public function match(string $question): ?FaqEntry
    {
        [$words, $filler] = $this->stem(mb_substr($question, 0, self::MAX_QUESTION_LENGTH));

        if ($words === []) {
            return null;
        }

        $best = null;
        $bestScore = [0.0, 0.0];
        $tied = false;

        foreach ($this->entriesWithWords() as [$entry, $entryWords, $questionWords]) {
            $topicWords = array_diff($questionWords, $filler);
            // [share of the visitor's words covered, share of the entry's own question covered]
            $score = [
                count(array_intersect($words, $entryWords)) / count($words),
                $topicWords === [] ? 0.0 : count(array_intersect($topicWords, $words)) / count($topicWords),
            ];

            if ($score > $bestScore) {
                [$best, $bestScore, $tied] = [$entry, $score, false];
            } elseif ($score === $bestScore) {
                $tied = true;
            }
        }

        return $bestScore[0] > self::MIN_COVERAGE && ! $tied ? $best : null;
    }

    /**
     * The question's stemmed words minus filler, and the filler words
     * stemmed the same way (so "wondering" drops whatever Postgres turns
     * it into).
     *
     * @return array{list<string>, list<string>}
     */
    private function stem(string $question): array
    {
        $row = DB::selectOne(
            "select array_to_string(tsvector_to_array(to_tsvector('english', ?)), ' ') as words,
                    array_to_string(tsvector_to_array(to_tsvector('english', ?)), ' ') as filler",
            [$question, implode(' ', self::FILLER)],
        );

        if (! is_object($row) || ! property_exists($row, 'words') || ! is_string($row->words)
            || ! property_exists($row, 'filler') || ! is_string($row->filler)) {
            throw new UnexpectedValueException('Postgres returned no words row.');
        }

        $filler = $this->wordList($row->filler);

        return [array_values(array_diff($this->wordList($row->words), $filler)), $filler];
    }

    /**
     * Approved entries, each with its stemmed question-and-keyword words
     * and its question's words alone.
     *
     * @return list<array{FaqEntry, list<string>, list<string>}>
     */
    private function entriesWithWords(): array
    {
        return array_values(FaqEntry::published()
            ->select(['id', 'question', 'answer', 'keywords', 'is_published', 'created_at', 'updated_at'])
            ->selectRaw("array_to_string(tsvector_to_array(search), ' ') as search_words")
            ->selectRaw("array_to_string(tsvector_to_array(to_tsvector('english', question)), ' ') as question_words")
            ->orderBy('id')
            ->get()
            ->map(function (FaqEntry $entry): array {
                $words = $entry->getAttribute('search_words');
                $questionWords = $entry->getAttribute('question_words');

                return [
                    $entry,
                    $this->wordList(is_string($words) ? $words : ''),
                    $this->wordList(is_string($questionWords) ? $questionWords : ''),
                ];
            })
            ->all());
    }

    /**
     * Postgres's space-separated words (stemmed words never hold spaces),
     * as a PHP list.
     *
     * @return list<string>
     */
    private function wordList(string $words): array
    {
        return array_values(array_filter(explode(' ', $words), filled(...)));
    }
}
