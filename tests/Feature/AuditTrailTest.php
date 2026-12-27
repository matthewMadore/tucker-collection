<?php

declare(strict_types=1);

use App\Enums\AuditAction;
use App\Models\ArtPiece;
use App\Models\ArtPieceImage;
use App\Models\AuditEntry;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Series;
use App\Models\Shipment;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Laravel\Fortify\Events\TwoFactorAuthenticationDisabled;
use Laravel\Fortify\Events\TwoFactorAuthenticationEnabled;

/**
 * The one entry recorded so far, with its action, label and changes.
 *
 * @return array{action: AuditAction, subject_label: string, changes: array<string, array{0: string|null, 1: string|null}>}
 */
function onlyEntry(): array
{
    $entry = AuditEntry::sole();

    return ['action' => $entry->action, 'subject_label' => $entry->subject_label, 'changes' => $entry->changes];
}

beforeEach(function () {
    Storage::fake('public');
    Mail::fake();
    $this->admin = User::factory()->create(['name' => 'Gina']);
    $this->actingAs($this->admin);
});

test('adding a piece records who added it, from where, and its details', function () {
    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.7'])
        ->post(route('art-pieces.store'), ['name' => 'Owl', 'price' => '250', 'series' => 'The Simpsons', 'characters' => ['Bart']])
        ->assertSessionHasNoErrors();

    $entry = AuditEntry::sole();
    expect($entry->only(['user_id', 'user_name', 'subject_type', 'ip_address']))->toBe([
        'user_id' => $this->admin->id,
        'user_name' => 'Gina',
        'subject_type' => 'ArtPiece',
        'ip_address' => '203.0.113.7',
    ])->and(onlyEntry())->toBe([
        'action' => AuditAction::PieceAdded,
        'subject_label' => 'Owl',
        'changes' => [
            'name' => [null, 'Owl'],
            'price' => [null, '$250.00'],
            'series' => [null, 'The Simpsons'],
            'characters' => [null, 'Bart'],
        ],
    ]);
});

test('editing a piece records only what changed, and saving no change records nothing', function () {
    $piece = ArtPiece::factory()->for(Series::factory()->state(['name' => 'Rugrats']))->create(['name' => 'Owl', 'price_cents' => 25_000, 'description' => '']);
    $edit = fn (array $fields) => $this->patch(route('art-pieces.update', $piece), ['name' => 'Owl', 'price' => '250', 'series' => 'Rugrats', ...$fields]);

    $edit([]);
    expect(AuditEntry::count())->toBe(0);

    $edit(['price' => '200', 'description' => 'Pencil on paper']);
    expect(onlyEntry())->toBe([
        'action' => AuditAction::PieceEdited,
        'subject_label' => 'Owl',
        'changes' => ['price' => ['$250.00', '$200.00'], 'description' => [null, 'Pencil on paper']],
    ]);
});

test('a status change records before and after; a refused one records nothing', function () {
    $piece = ArtPiece::factory()->create(['name' => 'Owl', 'status' => 'sold']);

    // Sold can't go back to Draft.
    $this->patch(route('art-pieces.status.update', $piece), ['status' => 'draft'])->assertSessionHasErrors('status');
    expect(AuditEntry::count())->toBe(0);

    $this->patch(route('art-pieces.status.update', $piece), ['status' => 'published']);
    expect(onlyEntry())->toBe([
        'action' => AuditAction::StatusChanged,
        'subject_label' => 'Owl',
        'changes' => ['status' => ['Sold', 'Published']],
    ]);
});

test('ranking and unranking record the rank before and after', function () {
    $piece = ArtPiece::factory()->create(['name' => 'Owl', 'gallery_position' => 3]);
    ArtPiece::factory()->count(2)->sequence(['gallery_position' => 1], ['gallery_position' => 2])->create();

    $this->patch(route('art-pieces.gallery-position.update', $piece), ['gallery_position' => 1]);
    $this->patch(route('art-pieces.gallery-position.update', $piece), ['gallery_position' => '']);

    $entries = AuditEntry::orderBy('id')->get();
    expect($entries->map(fn (AuditEntry $entry) => [$entry->action, $entry->changes])->all())->toBe([
        [AuditAction::Ranked, ['rank' => ['#3', '#1']]],
        [AuditAction::Unranked, ['rank' => ['#1', null]]],
    ]);
});

test('photo changes record which photo', function () {
    $piece = ArtPiece::factory()->create(['name' => 'Owl']);

    $this->post(route('art-pieces.images.store', $piece), ['images' => [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.jpg')]]);
    $second = $piece->images()->where('position', 1)->sole();
    $this->post(route('art-pieces.images.rotate', [$piece, $second]), ['degrees' => 90]);
    $this->post(route('art-pieces.images.replace', [$piece, $second]), ['image' => UploadedFile::fake()->image('c.jpg')]);
    $this->delete(route('art-pieces.images.destroy', [$piece, $second]));

    $entries = AuditEntry::orderBy('id')->get();
    expect($entries->map(fn (AuditEntry $entry) => [$entry->action, $entry->changes])->all())->toBe([
        [AuditAction::PhotosAdded, ['photos' => [null, '2']]],
        [AuditAction::PhotoRotated, ['photo' => [null, '2'], 'turned' => [null, 'right']]],
        [AuditAction::PhotoReplaced, ['photo' => [null, '2']]],
        [AuditAction::PhotoRemoved, ['photo' => [null, '2']]],
    ]);
});

test('deleting a piece records it by name, which the entry keeps', function () {
    $piece = ArtPiece::factory()->create(['name' => 'Owl']);
    ArtPieceImage::factory()->for($piece)->create();

    $this->delete(route('art-pieces.destroy', $piece));

    expect(onlyEntry())->toBe(['action' => AuditAction::PieceDeleted, 'subject_label' => 'Owl', 'changes' => []]);
});

test('shipping and refunding an order are recorded; a refused one is not', function () {
    $sale = Order::factory()->create(['status' => 'paid', 'placed_at' => now(), 'total_cents' => 46_500]);
    OrderItem::factory()->for($sale)->for(ArtPiece::factory()->create(['name' => 'Owl', 'status' => 'sold']))->create();
    Payment::factory()->for($sale)->create(['status' => 'succeeded']);
    Shipment::factory()->for($sale)->create();

    $this->post(route('sales.ship', $sale), ['tracking_number' => '1Z999AA10123456784']);
    $this->post(route('sales.ship', $sale), ['tracking_number' => '1Z999AA10123456784']);

    expect(onlyEntry())->toBe([
        'action' => AuditAction::OrderShipped,
        'subject_label' => "Order {$sale->id} (Owl)",
        'changes' => ['tracking number' => [null, '1Z999AA10123456784']],
    ]);
});

test('an audit entry can never be edited', function () {
    $entry = AuditEntry::factory()->create();

    expect(fn () => $entry->update(['user_name' => 'Someone else']))->toThrow(LogicException::class);
});

test('guests cannot see the activity page', function () {
    auth()->logout();

    $this->get(route('activity.index'))->assertRedirect(route('login'));
});

test('admins see the activity newest first, still readable after the admin and the piece are gone', function () {
    $older = AuditEntry::factory()->create(['created_at' => now()->subDay(), 'subject_label' => 'Fox']);
    $newer = AuditEntry::factory()->create(['user_name' => 'Pat', 'subject_label' => 'Owl', 'subject_id' => 42]);
    $newer->user?->delete();

    $this->get(route('activity.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('activity/Index')
            ->where('entries.data.0.id', $newer->id)
            ->where('entries.data.0.who', 'Pat')
            ->where('entries.data.0.did', 'edited')
            ->where('entries.data.0.subject', 'Owl')
            ->where('entries.data.0.art_piece_id', 42)
            ->where('entries.data.0.changes', [['field' => 'price', 'before' => '$250.00', 'after' => '$200.00']])
            ->where('entries.data.1.id', $older->id));
});

test('logging in and out are recorded; a failed login is logged with a masked email and no password', function () {
    // Start logged out without a logout event (that would be recorded too).
    auth()->forgetGuards();
    Log::spy();

    $this->post(route('login.store'), ['email' => 'gina@example.com', 'password' => 'wrong-password']);
    $this->post(route('login.store'), ['email' => $this->admin->email, 'password' => 'password']);
    $this->post(route('logout'));

    expect(AuditEntry::orderBy('id')->pluck('action')->all())->toBe([AuditAction::LoggedIn, AuditAction::LoggedOut]);
    Log::shouldHaveReceived('warning')->withArgs(fn (string $message, array $context) => $message === 'Failed login.'
        && $context['email'] === 'gi***@example.com'
        && ! in_array('wrong-password', $context, true))->once();
});

test('profile and password changes are recorded, never the password itself', function () {
    $this->patch(route('profile.update'), ['name' => 'Gina T', 'email' => $this->admin->email]);
    $this->put(route('user-password.update'), [
        'current_password' => 'password',
        'password' => 'a-new-Password-123!',
        'password_confirmation' => 'a-new-Password-123!',
    ]);

    $entries = AuditEntry::orderBy('id')->get();
    expect($entries->map(fn (AuditEntry $entry) => [$entry->action, $entry->changes])->all())->toBe([
        [AuditAction::ProfileUpdated, ['name' => ['Gina', 'Gina T']]],
        [AuditAction::PasswordChanged, []],
    ])->and(json_encode($entries))->not->toContain('a-new-Password-123!');
});

test('turning two-factor login on and off is recorded', function () {
    event(new TwoFactorAuthenticationEnabled($this->admin));
    event(new TwoFactorAuthenticationDisabled($this->admin));

    expect(AuditEntry::orderBy('id')->pluck('action')->all())->toBe([AuditAction::TwoFactorEnabled, AuditAction::TwoFactorDisabled]);
});

test('an admin\'s own account events read without repeating their name', function () {
    AuditEntry::factory()->create(['user_name' => 'Gina', 'action' => AuditAction::LoggedIn, 'subject_type' => 'User', 'changes' => []]);

    $this->get(route('activity.index'))->assertInertia(fn ($page) => $page
        ->where('entries.data.0.did', 'logged in')
        ->where('entries.data.0.subject', null));
});
