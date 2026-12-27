<?php

declare(strict_types=1);

use App\Models\User;

test('the admin pages live under /admin', function () {
    expect([
        route('dashboard', absolute: false),
        route('art-pieces.show', 7, absolute: false),
        route('sales.index', absolute: false),
        route('messages.index', absolute: false),
        route('activity.index', absolute: false),
        route('about.edit', absolute: false),
        route('profile.edit', absolute: false),
    ])->toBe([
        '/admin',
        '/admin/art-pieces/7',
        '/admin/sales',
        '/admin/messages',
        '/admin/activity',
        '/admin/about',
        '/admin/settings/profile',
    ]);
});

test('the old admin addresses redirect permanently, so bookmarks and the home-screen icon keep working', function (string $old, string $new) {
    $this->get($old)->assertMovedPermanently()->assertRedirect($new);
})->with([
    'dashboard (the phone icon)' => ['/dashboard', '/admin'],
    'a piece' => ['/art-pieces/7', '/admin/art-pieces/7'],
    'messages' => ['/messages', '/admin/messages'],
    'activity' => ['/activity', '/admin/activity'],
    'the About editor' => ['/about/edit', '/admin/about'],
    'sales' => ['/sales', '/admin/sales'],
    'a settings page' => ['/settings/profile', '/admin/settings/profile'],
]);

test('logging in lands on /admin, and the admin pages still need a login', function () {
    $user = User::factory()->create();

    $this->get('/admin')->assertRedirect(route('login'));
    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])->assertRedirect('/admin');
});

test('the public About page is still /about', function () {
    $this->get('/about')->assertOk()->assertInertia(fn ($page) => $page->component('gallery/About'));
});
