<?php

declare(strict_types=1);

use App\Data\Option;
use App\Enums\AnalyticsEventType;
use App\Enums\ContactTopic;
use App\Mail\ContactMessageReceived;
use App\Models\AnalyticsEvent;
use App\Models\ArtPiece;
use App\Models\ContactMessage;
use App\Models\User;
use Illuminate\Support\Facades\Mail;

/**
 * A valid contact form submission, with any fields replaced.
 *
 * @param  array<string, string|int|null>  $overrides
 * @return array<string, string|int|null>
 */
function contactForm(array $overrides = []): array
{
    return [
        'name' => 'Pat Buyer',
        'email' => 'pat@example.com',
        'topic' => 'question',
        'message' => 'Is this drawing still available?',
        ...$overrides,
    ];
}

beforeEach(function () {
    Mail::fake();
});

test('anyone can open the contact page and choose a topic', function () {
    $this->get(route('contact'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('gallery/Contact')
            ->where('piece', null)
            ->where('topics', array_map(fn (Option $option): array => $option->toArray(), ContactTopic::options())));
});

test('asking about a piece fills it in, but not a draft', function () {
    $piece = ArtPiece::factory()->create(['name' => 'Owl Storyboard', 'status' => 'published']);
    $draft = ArtPiece::factory()->create(['status' => 'draft']);

    $this->get(route('contact', ['piece' => $piece->id]))
        ->assertInertia(fn ($page) => $page->where('piece', ['id' => $piece->id, 'name' => 'Owl Storyboard', 'url' => "/art/{$piece->id}/owl-storyboard"]));

    $this->get(route('contact', ['piece' => $draft->id]))
        ->assertInertia(fn ($page) => $page->where('piece', null));
});

test('sending the form saves the message and emails every admin, replying to the visitor', function () {
    $admins = User::factory()->count(2)->create();
    $piece = ArtPiece::factory()->create(['status' => 'published']);

    $this->post(route('contact.store'), contactForm(['topic' => 'buy', 'art_piece_id' => $piece->id]))
        ->assertRedirect(route('contact'))
        ->assertSessionHasNoErrors();

    $message = ContactMessage::sole();
    expect($message->only(['name', 'email', 'message', 'art_piece_id']))->toBe([
        'name' => 'Pat Buyer',
        'email' => 'pat@example.com',
        'message' => 'Is this drawing still available?',
        'art_piece_id' => $piece->id,
    ])->and($message->topic)->toBe(ContactTopic::Buy)
        ->and($message->read_at)->toBeNull();

    Mail::assertQueued(ContactMessageReceived::class, fn (ContactMessageReceived $mail) => $mail->contactMessage->is($message)
        && $mail->hasTo($admins[0]->email)
        && $mail->hasTo($admins[1]->email)
        && $mail->hasReplyTo('pat@example.com'));
});

test('invalid messages are rejected and not saved', function (array $overrides, string $field) {
    $this->post(route('contact.store'), contactForm($overrides))->assertSessionHasErrors($field);

    expect(ContactMessage::count())->toBe(0);
    Mail::assertNothingQueued();
})->with([
    'missing name' => [['name' => ''], 'name'],
    'name too long' => [['name' => str_repeat('a', 121)], 'name'],
    'invalid email' => [['email' => 'not-an-email'], 'email'],
    'unknown topic' => [['topic' => 'refund'], 'topic'],
    'message too short' => [['message' => 'Hi'], 'message'],
    'message too long' => [['message' => str_repeat('a', 5001)], 'message'],
    'a piece that does not exist' => [['art_piece_id' => 999999], 'art_piece_id'],
]);

test('a draft piece cannot be asked about', function () {
    $draft = ArtPiece::factory()->create(['status' => 'draft']);

    $this->post(route('contact.store'), contactForm(['art_piece_id' => $draft->id]))
        ->assertSessionHasErrors(['art_piece_id' => 'That piece is no longer available to ask about.']);
});

test('a filled-in honeypot (a bot) is refused', function () {
    $this->post(route('contact.store'), contactForm(['website' => 'https://spam.example']))
        ->assertSessionHasErrors('website');

    expect(ContactMessage::count())->toBe(0);
});

test('a visitor can send only a few messages a minute', function () {
    foreach (range(1, 3) as $attempt) {
        $this->post(route('contact.store'), contactForm())->assertRedirect(route('contact'));
    }

    $this->post(route('contact.store'), contactForm())->assertTooManyRequests();
    expect(ContactMessage::count())->toBe(3);
});

test('guests cannot read the messages', function () {
    ContactMessage::factory()->create();

    $this->get(route('messages.index'))->assertRedirect(route('login'));
});

test('admins see messages newest first, marked new until they have seen them', function () {
    $this->actingAs(User::factory()->create());
    $piece = ArtPiece::factory()->create(['name' => 'Owl Storyboard']);
    $older = ContactMessage::factory()->read()->create(['created_at' => now()->subDay()]);
    $newer = ContactMessage::factory()->create(['topic' => ContactTopic::Buy, 'art_piece_id' => $piece->id]);

    $this->get(route('messages.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('messages/Index')
            ->where('messages.data.0.id', $newer->id)
            ->where('messages.data.0.topic', "I'd like to buy something")
            ->where('messages.data.0.piece', ['id' => $piece->id, 'name' => 'Owl Storyboard'])
            ->where('messages.data.0.is_new', true)
            ->where('messages.data.1.id', $older->id)
            ->where('messages.data.1.is_new', false));

    expect($newer->fresh()->read_at)->not->toBeNull();

    $this->get(route('messages.index'))
        ->assertInertia(fn ($page) => $page->where('messages.data.0.is_new', false));
});

test('a message is kept when the piece it was about is deleted', function () {
    $piece = ArtPiece::factory()->create();
    $message = ContactMessage::factory()->create(['art_piece_id' => $piece->id]);

    $piece->delete();

    expect($message->fresh()->art_piece_id)->toBeNull();
});

test('sending a message records an anonymous contact_sent event for analytics', function () {
    $piece = ArtPiece::factory()->create(['status' => 'published']);
    $visitorId = '0b5f9c2e-3f1a-4d8b-9c6e-7a1b2c3d4e5f';

    $this->post(route('contact.store'), contactForm(['art_piece_id' => $piece->id, 'visitor_id' => $visitorId]));

    $event = AnalyticsEvent::sole();
    expect($event->event_type)->toBe(AnalyticsEventType::ContactSent)
        ->and($event->only(['visitor_id', 'art_piece_id', 'path']))->toBe(['visitor_id' => $visitorId, 'art_piece_id' => $piece->id, 'path' => '/contact']);
});

test('the analytics visitor id must be a uuid if sent', function () {
    $this->post(route('contact.store'), contactForm(['visitor_id' => 'abc']))->assertSessionHasErrors('visitor_id');
});
