<?php

declare(strict_types=1);

namespace App\Providers;

use App\Contracts\PaymentGateway;
use App\Contracts\ShippingRateProvider;
use App\Gateways\FakeStripePaymentGateway;
use App\Gateways\FlatRateShippingProvider;
use App\Gateways\StripePaymentGateway;
use App\Gateways\UpsShippingRateProvider;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Stripe\StripeClient;

final class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Real Stripe when a secret key is configured, the fake otherwise.
        // phpunit.xml clears the key, so tests never call Stripe.
        $this->app->bind(PaymentGateway::class, function (): PaymentGateway {
            $secret = config('services.stripe.secret');

            return is_string($secret) && $secret !== ''
                ? new StripePaymentGateway(new StripeClient($secret))
                : new FakeStripePaymentGateway;
        });

        // Live UPS rates when UPS credentials are configured, the flat rate
        // otherwise. phpunit.xml clears UPS_CLIENT_ID.
        $this->app->bind(ShippingRateProvider::class, fn (): ShippingRateProvider => filled(config('services.ups.client_id'))
            ? UpsShippingRateProvider::fromConfig(new FlatRateShippingProvider)
            : new FlatRateShippingProvider);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();

        // Card-testing bots hammer checkout with stolen cards; cap attempts per IP.
        RateLimiter::for('checkout', fn (Request $request) => Limit::perMinute(10)->by($request->ip()));

        // The contact form is public: a few messages per visitor, so a bot
        // can't flood the admins' inbox.
        RateLimiter::for('contact', fn (Request $request) => [
            Limit::perMinute(3)->by($request->ip()),
            Limit::perDay(20)->by($request->ip()),
        ]);

        // Analytics beacons: plenty for real browsing, too few to flood.
        RateLimiter::for('events', fn (Request $request) => Limit::perMinute(120)->by($request->ip()));

        // "Update analytics now": a run takes about a minute anyway.
        RateLimiter::for('analytics-refresh', fn (Request $request) => Limit::perMinute(5)->by((string) $request->user()?->id));
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        // Outside production, Eloquent mistakes throw instead of passing
        // silently: lazy loading in a loop (an N+1 query), an attribute
        // dropped by create()/fill() because it isn't fillable or is
        // misspelled, and reading a column the query didn't select. In
        // production they'd only be logged noise, so they're off there.
        Model::shouldBeStrict(! app()->isProduction());

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
