<?php

declare(strict_types=1);

use App\Enums\AuditAction;
use App\Models\AuditEntry;
use App\Models\FaqEntry;
use App\Models\User;
use App\Services\FaqMatcher;

test('the answers page needs a login', function () {
    $this->get(route('faq.index'))->assertRedirect(route('login'));
    $this->post(route('faq.store'), ['question' => 'Hi?'])->assertRedirect(route('login'));
});

test('the store starts with unpublished questions waiting for answers, listed first', function () {
    $published = FaqEntry::factory()->create(['question' => 'Are you open on Sundays?']);

    expect(FaqEntry::where('is_published', false)->where('answer', '')->count())->toBe(16);

    $this->actingAs(User::factory()->create())
        ->get(route('faq.index'))
        ->assertInertia(fn ($page) => $page
            ->component('faq/Index')
            ->has('entries', 17)
            ->where('entries.0.is_published', false)
            ->where('entries.16.id', $published->id));
});

test('an admin can add an answer, and it is recorded', function () {
    $this->actingAs(User::factory()->create());

    $this->post(route('faq.store'), [
        'question' => ' Do you gift wrap? ',
        'answer' => 'Yes, just ask.',
        'keywords' => 'gift present wrap',
        'is_published' => true,
    ])->assertRedirect(route('faq.index'));

    $entry = FaqEntry::where('question', 'Do you gift wrap?')->sole();
    expect($entry->is_published)->toBeTrue()
        ->and(AuditEntry::sole()->action)->toBe(AuditAction::FaqAdded)
        ->and(AuditEntry::sole()->changes['answer'])->toBe([null, 'Yes, just ask.']);
});

test('a published answer must have an answer; a draft need not', function () {
    $this->actingAs(User::factory()->create());

    $this->post(route('faq.store'), ['question' => 'Gift wrap?', 'answer' => '', 'is_published' => true])
        ->assertSessionHasErrors(['answer' => 'Write the answer before publishing.']);

    $this->post(route('faq.store'), ['question' => 'Gift wrap?', 'answer' => '', 'is_published' => false])
        ->assertSessionHasNoErrors();
});

test('writing an answer and publishing it puts it in the chat, and is recorded', function () {
    $this->actingAs(User::factory()->create());
    $draft = FaqEntry::where('question', 'Do you take offers?')->sole();

    expect(app(FaqMatcher::class)->match('any discounts?'))->toBeNull();

    $this->put(route('faq.update', $draft), [
        'question' => 'Do you take offers?',
        'answer' => 'Prices are firm, but ask about bundles.',
        'keywords' => $draft->keywords,
        'is_published' => true,
    ])->assertRedirect(route('faq.index'));

    expect(app(FaqMatcher::class)->match('any discounts?')?->id)->toBe($draft->id)
        ->and(AuditEntry::sole()->changes)->toBe([
            'answer' => [null, 'Prices are firm, but ask about bundles.'],
            'published' => ['No', 'Yes'],
        ]);
});

test('saving without changes records nothing', function () {
    $this->actingAs(User::factory()->create());
    $entry = FaqEntry::factory()->create();

    $this->put(route('faq.update', $entry), $entry->only(['question', 'answer', 'keywords', 'is_published']));

    expect(AuditEntry::count())->toBe(0);
});

test('an admin can delete an answer, and it is recorded', function () {
    $this->actingAs(User::factory()->create());
    $entry = FaqEntry::factory()->create(['question' => 'Gift wrap?']);

    $this->delete(route('faq.destroy', $entry))->assertRedirect(route('faq.index'));

    expect(FaqEntry::find($entry->id))->toBeNull()
        ->and(AuditEntry::sole()->action)->toBe(AuditAction::FaqDeleted)
        ->and(AuditEntry::sole()->subject_label)->toBe('the answer to "Gift wrap?"');
});

test('trying a question shows which published answer it gets', function () {
    $entry = FaqEntry::factory()->create(['question' => 'Do you gift wrap?']);
    $this->actingAs(User::factory()->create());

    $this->get(route('faq.index', ['try' => 'gift wrapping?']))
        ->assertInertia(fn ($page) => $page->where('tried.question', 'gift wrapping?')->where('tried.match.id', $entry->id));
    $this->get(route('faq.index', ['try' => 'anything with bart?']))
        ->assertInertia(fn ($page) => $page->where('tried.match', null));
    $this->get(route('faq.index'))
        ->assertInertia(fn ($page) => $page->where('tried', null));
});

test('the starting questions each catch their own wordings once answered', function (string $question, string $expected) {
    FaqEntry::query()->update(['answer' => 'An answer.', 'is_published' => true]);

    expect(app(FaqMatcher::class)->match($question)?->question)->toBe($expected);
})->with([
    ['how much to ship', 'How much is shipping?'],
    ['do u ship to canada', 'Do you ship internationally?'],
    ['when will it arrive', 'How long does shipping take?'],
    ['will it be packed safely', 'How is the art packed?'],
    ['is this real or a print', 'Are these originals or prints?'],
    ['do they have a COA', 'Is there a certificate of authenticity?'],
    ['shipping?', 'How much is shipping?'],
    // "Where did you get these?" is all filler, so it's left for the AI step.
    ['where did these come from', 'Where does the art come from?'],
    ['can i get a refund', 'Can I return a piece?'],
    ['is it framed', 'Do pieces come framed?'],
    ['would you take less', 'Do you take offers?'],
    ['how do i buy this', 'How do I pay?'],
    ['do you take paypal', 'How do I pay?'],
    ['can you reserve it for me', 'Can you hold a piece for me?'],
    ['is this on ebay', 'Do you sell on eBay too?'],
    ['how big is it', 'What size are the drawings?'],
    ['will it fade in the sun', 'How should I care for animation art?'],
    ['any more pictures?', 'Can I see more photos of a piece?'],
]);
