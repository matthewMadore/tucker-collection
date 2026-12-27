<?php

declare(strict_types=1);

use App\Enums\ChatAnswerSource;
use App\Models\ArtPiece;
use App\Models\Character;
use App\Models\ChatQuestion;
use App\Models\FaqEntry;
use App\Models\Series;
use App\Services\ChatAssistant;
use App\Services\GalleryFilterMatcher;

/**
 * A gallery like the real one: two series and their characters, each in
 * a published piece.
 */
beforeEach(function () {
    $this->simpsons = Series::factory()->create(['name' => 'The Simpsons', 'slug' => 'the-simpsons']);
    $this->spongebob = Series::factory()->create(['name' => 'SpongeBob SquarePants', 'slug' => 'spongebob-squarepants']);

    $characters = [
        'Bart Simpson' => $this->simpsons, 'Homer Simpson' => $this->simpsons, 'Sideshow Bob' => $this->simpsons,
        'Patrick Star' => $this->spongebob, 'Squidward Tentacles' => $this->spongebob, 'Mr. Krabs' => $this->spongebob,
    ];

    foreach ($characters as $name => $series) {
        ArtPiece::factory()->create(['status' => 'published', 'series_id' => $series->id])
            ->characters()->attach(Character::factory()->create(['name' => $name, 'slug' => Str::slug($name)]));
    }
});

test('names, however they\'re typed, offer the right filter', function (string $question, string $expected) {
    expect(app(GalleryFilterMatcher::class)->match($question)?->name)->toBe($expected);
})->with([
    ['do you have sponge bob art?', 'SpongeBob SquarePants'],
    ['any SPONGEBOB?', 'SpongeBob SquarePants'],
    ['simpsons stuff?', 'The Simpsons'],
    ['got any Patrick drawings', 'Patrick Star'],
    ['anything with Bart?', 'Bart Simpson'],
    ["Bart's sketches", 'Bart Simpson'],
    ['squidward!!', 'Squidward Tentacles'],
    ['do you have mr krabs', 'Mr. Krabs'],
    ['sideshow bob please', 'Sideshow Bob'],
]);

test('ordinary words don\'t offer a filter', function (string $question) {
    expect(app(GalleryFilterMatcher::class)->match($question))->toBeNull();
})->with([
    'a word containing a short name' => ['do you barter?'],
    'a common short word' => ['how much is shipping?'],
    'a name not in the gallery' => ['any Futurama?'],
]);

test('the offer counts the gallery\'s pieces and links to its filter', function () {
    $offer = app(GalleryFilterMatcher::class)->match('spongebob?');

    expect($offer->count)->toBe(3)
        ->and($offer->url)->toBe('/?series=spongebob-squarepants')
        ->and($offer->analyticsFilter)->toBe('spongebob-squarepants')
        ->and($offer->question())->toBe('Yes! We have 3 SpongeBob SquarePants pieces. Want me to show them?')
        ->and($offer->buttonLabel())->toBe('Show SpongeBob SquarePants pieces');

    $patrick = app(GalleryFilterMatcher::class)->match('patrick?');
    expect($patrick->url)->toBe('/?character=patrick-star')
        ->and($patrick->analyticsFilter)->toBe('character:patrick-star')
        ->and($patrick->question())->toBe('Yes! We have 1 piece with Patrick Star. Want me to show it?');
});

test('series and characters with nothing in the gallery aren\'t offered', function () {
    $futurama = Series::factory()->create(['name' => 'Futurama', 'slug' => 'futurama']);
    ArtPiece::factory()->create(['status' => 'draft', 'series_id' => $futurama->id]);
    ArtPiece::factory()->create(['status' => 'sold', 'series_id' => $futurama->id]);

    expect(app(GalleryFilterMatcher::class)->match('futurama?'))->toBeNull();
});

test('the chat offers the filter for free, before the AI', function () {
    $answer = app(ChatAssistant::class)->answer('got any Patrick drawings', null, false);

    expect($answer->source)->toBe(ChatAnswerSource::Filter)
        ->and($answer->text)->toBe('Yes! We have 1 piece with Patrick Star. Want me to show it?')
        ->and($answer->filter?->url)->toBe('/?character=patrick-star');
});

test('an FAQ answer comes with the filter too', function () {
    FaqEntry::factory()->create(['question' => 'Do you have SpongeBob art?', 'answer' => 'Lots!']);

    $answer = app(ChatAssistant::class)->answer('do you have spongebob art', null, false);

    expect($answer->source)->toBe(ChatAnswerSource::Faq)
        ->and($answer->text)->toBe('Lots!')
        ->and($answer->filter?->url)->toBe('/?series=spongebob-squarepants');
});

test('the chat endpoint sends the filter button, and the question is kept', function () {
    $this->postJson(route('chat.ask'), ['question' => 'sponge bob?'])
        ->assertOk()
        ->assertJsonPath('source', 'filter')
        ->assertJsonPath('filter', [
            'label' => 'Show SpongeBob SquarePants pieces',
            'url' => '/?series=spongebob-squarepants',
            'analytics' => 'spongebob-squarepants',
        ]);

    expect(ChatQuestion::sole()->source)->toBe(ChatAnswerSource::Filter);

    $this->postJson(route('chat.ask'), ['question' => 'shipping?'])->assertJsonPath('filter', null);
});
