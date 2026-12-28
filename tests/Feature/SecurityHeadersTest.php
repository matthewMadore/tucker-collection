<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;

test('pages forbid framing by other sites and send the other security headers', function () {
    $this->get(route('home'))
        ->assertOk()
        ->assertHeader('X-Frame-Options', 'DENY')
        ->assertHeader('Content-Security-Policy', "frame-ancestors 'none'")
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
        ->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');
});

test('the admin pages send the security headers too', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('dashboard'))
        ->assertOk()
        ->assertHeader('X-Frame-Options', 'DENY');
});

test('browsers are told to keep using HTTPS only on HTTPS requests', function () {
    $this->get('https://localhost/')->assertHeader('Strict-Transport-Security', 'max-age=31536000');
    $this->get('http://localhost/')->assertHeaderMissing('Strict-Transport-Security');
});

test('only a known appearance cookie value reaches the page script', function (string $cookie, string $expected) {
    $this->withUnencryptedCookie('appearance', $cookie)
        ->get(route('home'))
        ->assertOk()
        ->assertSee("const appearance = '{$expected}';", false);
})->with([
    'dark' => ['dark', 'dark'],
    'light' => ['light', 'light'],
    'anything else' => ["x';alert(1)//", 'system'],
]);

test('a JSON "not found" doesn\'t name the internal model, even with debug off', function () {
    config(['app.debug' => false]);

    $this->withoutMiddleware(ValidateCsrfToken::class)
        ->postJson('/art/999999/checkout', [])
        ->assertNotFound()
        ->assertExactJson(['message' => 'Not found.']);
});
