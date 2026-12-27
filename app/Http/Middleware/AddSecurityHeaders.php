<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Browser security headers on every page the app serves.
 *
 * - No other site may show these pages in a frame, so nobody can lay an
 *   invisible copy of the admin under their own buttons (clickjacking).
 *   Stripe's card form is a frame inside our page, which is still allowed.
 * - Browsers must trust each file's declared type rather than guess it.
 * - Other sites only learn the domain a visitor came from, not the page.
 * - Over HTTPS, browsers remember to use HTTPS for a year (HSTS), so a
 *   network can't quietly downgrade a visit to plain HTTP.
 */
final class AddSecurityHeaders
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('Content-Security-Policy', "frame-ancestors 'none'");
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');

        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000');
        }

        return $response;
    }
}
