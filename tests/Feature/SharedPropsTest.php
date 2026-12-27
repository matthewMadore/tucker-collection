<?php

declare(strict_types=1);

use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Http\Request;
use Inertia\Middleware;

test('the app shares everything Inertia itself shares, plus its own props', function () {
    $request = Request::create('/');
    $request->setLaravelSession(app('session.store'));

    $ours = array_keys((new HandleInertiaRequests)->share($request));
    $inertias = array_keys((new Middleware)->share($request));

    expect($ours)->toContain(...$inertias)
        ->and($ours)->toBe(['errors', 'name', 'shopEnabled', 'underConstruction', 'stripeKey', 'chatEnabled', 'auth']);
});

test('a page gets the shared props', function () {
    $this->get(route('about'))->assertInertia(fn ($page) => $page
        ->where('name', config('app.name'))
        ->where('auth.user', null)
        ->has('shopEnabled')
        ->has('underConstruction'));
});
