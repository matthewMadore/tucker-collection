<?php

declare(strict_types=1);

use App\Enums\ChatAnswerSource;
use App\Models\ArtPiece;
use App\Models\ChatQuestion;
use App\Models\FaqEntry;
use App\Models\User;
use App\Services\PersonalDataMask;

test('each visitor question is kept with what it got', function () {
    $entry = FaqEntry::factory()->create(['question' => 'Do you ship internationally?', 'answer' => 'Worldwide.', 'keywords' => 'canada']);
    $piece = ArtPiece::factory()->create(['status' => 'published']);

    $this->postJson(route('chat.ask'), ['question' => 'ship to canada?', 'piece' => $piece->id]);
    $this->postJson(route('chat.ask'), ['question' => 'anything with bart?']);

    [$answered, $unanswered] = ChatQuestion::orderBy('id')->get()->all();
    expect($answered->source)->toBe(ChatAnswerSource::Faq)
        ->and($answered->answer)->toBe('Worldwide.')
        ->and($answered->faq_entry_id)->toBe($entry->id)
        ->and($answered->art_piece_id)->toBe($piece->id)
        ->and($unanswered->source)->toBe(ChatAnswerSource::Store)
        ->and($unanswered->answer)->toBeNull();
});

test('emails and phone or card numbers are masked before saving', function (string $typed, string $saved) {
    $this->postJson(route('chat.ask'), ['question' => $typed]);

    expect(ChatQuestion::sole()->question)->toBe($saved);
})->with([
    'email' => ['email me at gina.fan+art@example.com please', 'email me at [email] please'],
    'phone' => ['call 503-555-0142 or (503) 555 0199', 'call [number] or ([number]'],
    'card' => ['my card is 4242 4242 4242 4242', 'my card is [number]'],
    'prices and years kept' => ['is the 1995 one still $1,200.00?', 'is the 1995 one still $1,200.00?'],
]);

test('bots\' questions aren\'t kept', function () {
    $this->withHeader('User-Agent', 'Googlebot/2.1')->postJson(route('chat.ask'), ['question' => 'shipping?']);

    expect(ChatQuestion::count())->toBe(0);
});

test('questions are deleted after 90 days', function () {
    $old = ChatQuestion::factory()->create(['created_at' => now()->subDays(91)]);
    $recent = ChatQuestion::factory()->create(['created_at' => now()->subDays(89)]);

    $this->artisan('model:prune', ['--model' => [ChatQuestion::class]])->assertSuccessful();

    expect(ChatQuestion::find($old->id))->toBeNull()
        ->and(ChatQuestion::find($recent->id))->not->toBeNull();
});

test('admins see what people asked, newest first; guests can\'t', function () {
    $this->get(route('chat-questions.index'))->assertRedirect(route('login'));

    ChatQuestion::factory()->create(['question' => 'Older?', 'created_at' => now()->subDay()]);
    ChatQuestion::factory()->create(['question' => 'Newer?', 'source' => ChatAnswerSource::Ai, 'answer' => 'Yes.']);

    $this->actingAs(User::factory()->create())
        ->get(route('chat-questions.index'))
        ->assertInertia(fn ($page) => $page
            ->component('chat-questions/Index')
            ->where('questions.data.0.question', 'Newer?')
            ->where('questions.data.0.source', 'ai')
            ->where('questions.data.1.question', 'Older?')
            ->where('keepDays', 90));
});

test('"Save as FAQ" starts a new answer with the question', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('faq.create', ['question' => 'Do you gift wrap?', 'answer' => 'Yes, ask at checkout.']))
        ->assertInertia(fn ($page) => $page
            ->where('prefill.question', 'Do you gift wrap?')
            ->where('prefill.answer', 'Yes, ask at checkout.')
            ->where('entry', null));
});

test('the mask leaves ordinary text alone', function () {
    expect(app(PersonalDataMask::class)->mask('Do you ship to the UK? Sideshow Bob, 1992.'))
        ->toBe('Do you ship to the UK? Sideshow Bob, 1992.');
});
