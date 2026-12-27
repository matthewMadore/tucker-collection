<?php

declare(strict_types=1);

use App\Models\ArtPiece;
use App\Models\FaqEntry;

test('a question the FAQ answers gets that answer', function () {
    FaqEntry::factory()->create(['question' => 'Do you ship internationally?', 'answer' => 'Yes, worldwide.', 'keywords' => 'canada']);

    $this->postJson(route('chat.ask'), ['question' => 'do u ship to canada?'])
        ->assertOk()
        ->assertExactJson(['answer' => 'Yes, worldwide.', 'source' => 'faq', 'matched_question' => 'Do you ship internationally?', 'filter' => null]);
});

test('a question no published answer covers gets none, so the chat offers the store', function () {
    FaqEntry::factory()->draft()->create(['question' => 'Do you gift wrap?', 'answer' => 'Not yet published.']);

    $this->postJson(route('chat.ask'), ['question' => 'gift wrap?'])
        ->assertOk()
        ->assertExactJson(['answer' => null, 'source' => 'store', 'matched_question' => null, 'filter' => null]);
});

test('a question is required and kept short', function (string $question) {
    $this->postJson(route('chat.ask'), ['question' => $question])->assertUnprocessable()->assertJsonValidationErrors('question');
})->with([
    'empty' => [''],
    'too long' => [str_repeat('a', 501)],
]);

test('a visitor asking too fast is slowed down', function () {
    foreach (range(1, 10) as $ignored) {
        $this->postJson(route('chat.ask'), ['question' => 'shipping?'])->assertOk();
    }

    $this->postJson(route('chat.ask'), ['question' => 'shipping?'])->assertTooManyRequests();
});

test('the chat shows once an answer is published', function () {
    $this->get(route('home'))->assertInertia(fn ($page) => $page->where('chatEnabled', false));

    FaqEntry::factory()->create();

    $this->get(route('home'))->assertInertia(fn ($page) => $page->where('chatEnabled', true));
});

test('sending an unanswered question to the store starts the message with it', function () {
    $piece = ArtPiece::factory()->create(['status' => 'published']);

    $this->get(route('contact', ['piece' => $piece->id, 'question' => '  is the frame original?  ']))
        ->assertInertia(fn ($page) => $page
            ->where('question', 'is the frame original?')
            ->where('piece.id', $piece->id));

    $this->get(route('contact', ['question' => str_repeat('a', 600)]))
        ->assertInertia(fn ($page) => $page->where('question', str_repeat('a', 500)));

    $this->get(route('contact'))->assertInertia(fn ($page) => $page->where('question', ''));
});
