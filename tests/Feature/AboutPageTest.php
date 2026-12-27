<?php

declare(strict_types=1);

use App\Enums\AuditAction;
use App\Models\AuditEntry;
use App\Models\SitePage;
use App\Models\User;

test('visitors see the saved About text, split into paragraphs at blank lines', function () {
    SitePage::about()->update([
        'heading' => 'Hi, I\'m Gina',
        'body' => "First paragraph.\nSame paragraph, new line.\n\n\nSecond paragraph.\r\n\r\nThird.",
        'caption' => '',
    ]);

    $this->get(route('about'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('gallery/About')
            ->where('heading', 'Hi, I\'m Gina')
            ->where('paragraphs', ["First paragraph.\nSame paragraph, new line.", 'Second paragraph.', 'Third.'])
            ->where('caption', ''));
});

test('the About page starts with the text it had before it was editable', function () {
    $this->get(route('about'))->assertInertia(fn ($page) => $page
        ->where('heading', 'About The Tucker Collection')
        ->where('caption', 'A corner of the collection.')
        ->has('paragraphs', 3));
});

test('guests cannot open the editor or save', function () {
    $this->get(route('about.edit'))->assertRedirect(route('login'));
    $this->put(route('about.update'), ['heading' => 'Hacked', 'body' => 'x'])->assertRedirect(route('login'));

    expect(SitePage::about()->heading)->toBe('About The Tucker Collection');
});

test('an admin edits the text, and the change is in the Activity log', function () {
    $this->actingAs(User::factory()->create(['name' => 'Gina']));

    $this->get(route('about.edit'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('about/Edit')
            ->where('heading', 'About The Tucker Collection')
            ->where('caption', 'A corner of the collection.'));

    $this->put(route('about.update'), ['heading' => '  About me  ', 'body' => "Hello.\n\nWelcome.", 'caption' => 'My wall'])
        ->assertRedirect(route('about.edit'))
        ->assertSessionHasNoErrors();

    expect(SitePage::about()->only(['heading', 'body', 'caption']))->toBe(['heading' => 'About me', 'body' => "Hello.\n\nWelcome.", 'caption' => 'My wall']);
    $entry = AuditEntry::sole();
    expect([$entry->user_name, $entry->action, $entry->subject_label, array_keys($entry->changes)])
        ->toBe(['Gina', AuditAction::PageEdited, 'the About page', ['heading', 'text', 'caption']]);
});

test('saving without changes records nothing', function () {
    $this->actingAs(User::factory()->create());
    $page = SitePage::about();

    $this->put(route('about.update'), ['heading' => $page->heading, 'body' => $page->body, 'caption' => $page->caption]);

    expect(AuditEntry::count())->toBe(0);
});

test('the text is validated', function (array $fields, string $error) {
    $this->actingAs(User::factory()->create());

    $this->put(route('about.update'), ['heading' => 'About', 'body' => 'Text', ...$fields])->assertSessionHasErrors($error);

    expect(SitePage::about()->heading)->toBe('About The Tucker Collection');
})->with([
    'no heading' => [['heading' => ''], 'heading'],
    'heading too long' => [['heading' => str_repeat('a', 121)], 'heading'],
    'no text' => [['body' => ''], 'body'],
    'text too long' => [['body' => str_repeat('a', 10_001)], 'body'],
    'caption too long' => [['caption' => str_repeat('a', 201)], 'caption'],
]);
