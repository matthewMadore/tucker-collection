<?php

declare(strict_types=1);

use App\Http\Middleware\AddSecurityHeaders;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Services\ErrorAlerts;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->encryptCookies(except: ['appearance']);

        /*
         * Stripe can't send a CSRF token; the webhook verifies Stripe's signature instead.
         * Analytics beacons can't either; they only accept anonymous, validated events.
         */
        $middleware->validateCsrfTokens(except: ['stripe/webhook', 'events']);

        $middleware->web(append: [
            AddSecurityHeaders::class,
            HandleAppearance::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Errors are still logged as usual; this also emails the owners.
        $exceptions->report(function (Throwable $error): void {
            app(ErrorAlerts::class)->send($error);
        });

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        /*
         * A missing record's JSON 404 would name the model and id ("No query
         * results for model [App\Models\ArtPiece] 999"), even with debug
         * off. Callers get a plain message; the details stay in the logs.
         */
        $exceptions->render(function (NotFoundHttpException $error, Request $request): ?JsonResponse {
            return $request->expectsJson() ? response()->json(['message' => __('Not found.')], 404) : null;
        });
    })->create();
