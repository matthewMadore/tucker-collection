<?php

declare(strict_types=1);

use App\Enums\AuditAction;
use App\Models\AnalyticsEvent;
use App\Models\ArtPiece;
use App\Models\AuditEntry;
use App\Models\User;

test('adding a piece can mark it as a scene, and editing can turn that off', function () {
    $this->actingAs(User::factory()->create());

    $this->post(route('art-pieces.store'), ['name' => 'Sideshow Bob', 'price' => '425', 'is_scene' => '1'])->assertSessionHasNoErrors();
    $piece = ArtPiece::sole();
    expect($piece->is_scene)->toBeTrue();

    $this->patch(route('art-pieces.update', $piece), ['name' => 'Sideshow Bob', 'price' => '425', 'is_scene' => '0']);
    expect($piece->fresh()->is_scene)->toBeFalse()
        ->and(AuditEntry::where('action', AuditAction::PieceEdited)->sole()->changes)->toBe(['scene' => ['Yes', null]]);
});

test('a piece is not a scene unless marked', function () {
    $this->actingAs(User::factory()->create());

    $this->post(route('art-pieces.store'), ['name' => 'Owl', 'price' => '10']);

    expect(ArtPiece::sole()->is_scene)->toBeFalse();
});

test('a scene\'s URL says scene, unless its name already does', function () {
    $bob = ArtPiece::factory()->create(['name' => 'Sideshow Bob', 'is_scene' => true]);
    $named = ArtPiece::factory()->create(['name' => 'Extended scene- Sideshow Bob', 'is_scene' => true]);
    $plain = ArtPiece::factory()->create(['name' => 'Sideshow Bob']);

    expect($bob->publicUrl())->toBe("/art/{$bob->id}/scene-sideshow-bob")
        ->and($named->publicUrl())->toBe("/art/{$named->id}/extended-scene-sideshow-bob")
        ->and($plain->publicUrl())->toBe("/art/{$plain->id}/sideshow-bob");
});

test('turning scene on moves the URL, and the old one redirects', function () {
    $piece = ArtPiece::factory()->create(['name' => 'Sideshow Bob', 'status' => 'published']);
    $old = $piece->publicUrl();

    $piece->update(['is_scene' => true]);

    $this->get($old)->assertMovedPermanently()->assertRedirect("/art/{$piece->id}/scene-sideshow-bob");
});

test('the Scenes filter shows only scenes, and is offered once a gallery piece is one', function () {
    $owl = ArtPiece::factory()->create(['status' => 'published']);
    $this->get(route('home'))->assertInertia(fn ($page) => $page->where('hasScenes', false));

    $scene = ArtPiece::factory()->create(['status' => 'published', 'is_scene' => true]);
    ArtPiece::factory()->create(['status' => 'draft', 'is_scene' => true]);

    $this->get(route('home'))->assertInertia(fn ($page) => $page
        ->where('hasScenes', true)
        ->has('artPieces.data', 2));
    $this->get(route('home', ['show' => 'scenes']))->assertInertia(fn ($page) => $page
        ->where('scenesOnly', true)
        ->has('artPieces.data', 1)
        ->where('artPieces.data.0.id', $scene->id)
        ->where('artPieces.data.0.is_scene', true));
    expect($owl->is_scene)->toBeFalse();
});

test('a scene\'s page knows it is a scene', function () {
    $piece = ArtPiece::factory()->create(['status' => 'published', 'is_scene' => true]);

    $this->get($piece->publicUrl())->assertInertia(fn ($page) => $page->where('artPiece.is_scene', true));
});

test('using the Scenes filter is recorded for analytics', function () {
    $this->postJson(route('events.store'), [
        'event_uuid' => fake()->uuid(),
        'event_type' => 'filter_used',
        'visitor_id' => fake()->uuid(),
        'path' => '/',
        'filter' => 'scenes',
    ])->assertNoContent();

    expect(AnalyticsEvent::sole()->filter)->toBe('scenes');
});
