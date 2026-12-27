<?php

declare(strict_types=1);

use App\Models\FaqEntry;
use App\Services\FaqMatcher;

/**
 * An evaluation set: a small bank like the real one, and the ways people
 * actually type, each with the entry it must reach (or none: those go to
 * the next step).
 */
beforeEach(function () {
    $bank = [
        'shipping' => ['How much is shipping?', 'cost price fee postage mail send deliver delivery'],
        'international' => ['Do you ship internationally?', 'send canada mexico uk europe overseas abroad worldwide country countries'],
        'original' => ['Are these originals or prints?', 'real authentic genuine copy reproduction fake certificate coa'],
        'returns' => ['Can I return a piece?', 'refund exchange money back'],
        'framed' => ['Do pieces come framed?', 'frame framing matted mat glass'],
        'offers' => ['Do you take offers?', 'discount negotiate lower deal haggle'],
    ];

    $this->entries = collect($bank)->map(fn (array $entry) => FaqEntry::factory()->create(['question' => $entry[0], 'keywords' => $entry[1]]));
});

test('everyday phrasings reach the right answer', function (string $question, string $expected) {
    expect(app(FaqMatcher::class)->match($question)?->id)->toBe($this->entries[$expected]->id);
})->with([
    ['how much is shipping', 'shipping'],
    ['Shipping cost?', 'shipping'],
    ['whats the postage', 'shipping'],
    ['do u ship to canada', 'international'],
    ['Can you send it overseas?', 'international'],
    ['Hi! Do you ship to the UK? Thanks', 'international'],
    ['is this real or a print', 'original'],
    ['are they authentic?', 'original'],
    ['do you have a certificate of authenticity', 'original'],
    ['can I get a refund', 'returns'],
    ['returns?', 'returns'],
    ['is the art framed', 'framed'],
    ['would you take an offer on this piece', 'offers'],
    ['any discounts?', 'offers'],
]);

test('questions the bank can\'t answer are left for the next step', function (string $question) {
    expect(app(FaqMatcher::class)->match($question))->toBeNull();
})->with([
    'about the catalog' => ['anything with sideshow bob under 200?'],
    'two questions at once' => ['do you ship to canada and is the bob one still available'],
    'just a greeting' => ['hi'],
    'only filler' => ['hello, thank you so much!'],
    'off topic' => ['write me a poem about cats'],
    'empty' => [''],
]);

test('a tie goes to the answer whose own question is covered most; an exact tie is not guessed', function () {
    $live = FaqEntry::factory()->create(['question' => 'Where do you live?']);
    FaqEntry::factory()->create(['question' => 'Do you live stream?']);

    expect(app(FaqMatcher::class)->match('live?')?->id)->toBe($live->id);

    $live->delete();
    FaqEntry::factory()->create(['question' => 'Do you live chat?']);

    expect(app(FaqMatcher::class)->match('live?'))->toBeNull();
});

test('drafts are never matched', function () {
    $draft = FaqEntry::factory()->draft()->create(['question' => 'Do you sell gift cards?']);

    expect(app(FaqMatcher::class)->match('gift cards?'))->toBeNull();

    $draft->update(['is_published' => true]);
    expect(app(FaqMatcher::class)->match('gift cards?')?->id)->toBe($draft->id);
});

test('an edited question or new keywords are matched right away', function () {
    $entry = $this->entries['framed'];

    expect(app(FaqMatcher::class)->match('is it in a shadowbox'))->toBeNull();

    $entry->update(['keywords' => $entry->keywords.' shadowbox']);

    expect(app(FaqMatcher::class)->match('is it in a shadowbox')?->id)->toBe($entry->id);
});

test('only the start of a very long message is read', function () {
    // Read in full, "refund" would make this two questions (no match).
    $question = 'Do you ship to Canada? '.str_repeat('x', FaqMatcher::MAX_QUESTION_LENGTH).' refund';

    expect(app(FaqMatcher::class)->match($question)?->id)->toBe($this->entries['international']->id);
});
