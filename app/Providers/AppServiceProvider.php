<?php

declare(strict_types=1);

namespace App\Providers;

use Anthropic\Client;
use App\Contracts\ChatModel;
use App\Contracts\PaymentGateway;
use App\Contracts\ShippingRateProvider;
use App\Gateways\AnthropicChatModel;
use App\Gateways\FakeStripePaymentGateway;
use App\Gateways\FlatRateShippingProvider;
use App\Gateways\NullChatModel;
use App\Gateways\StripePaymentGateway;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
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
        /*
         * Real Stripe when a secret key is configured, the fake otherwise.
         * phpunit.xml clears the key, so tests never call Stripe.
         */
        $this->app->bind(PaymentGateway::class, function (): PaymentGateway {
            $secret = config('services.stripe.secret');

            return is_string($secret) && $secret !== ''
                ? new StripePaymentGateway(new StripeClient([
                    'api_key' => $secret,
                    // Retries network failures; safe, since each call carries an idempotency key.
                    'max_network_retries' => 2,
                ]))
                : new FakeStripePaymentGateway;
        });

        /*
         * A flat rate for now. Live UPS rates need a UPS business account;
         * that code is set aside on the keep/ups-shipping branch (see
         * docs/project/checkout.md, "Live UPS rates").
         */
        $this->app->bind(ShippingRateProvider::class, FlatRateShippingProvider::class);

        /*
         * The chat's AI step: Claude when there's a key, otherwise none (the
         * chat offers the store instead), so a laptop never calls the API.
         */
        $this->app->bind(ChatModel::class, function (): ChatModel {
            $key = Config::string('services.anthropic.key');

            return $key !== ''
                ? new AnthropicChatModel(
                    new Client(apiKey: $key, requestOptions: ['timeout' => 20.0, 'maxRetries' => 1]),
                    Config::string('chat.model'),
                )
                : new NullChatModel;
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();

        /*
         * Record ids in web addresses are numbers. Anything else (/art/abc)
         * is a 404 at the router, instead of reaching Postgres, which refuses
         * to compare an integer column with "abc" (a 500 and an error alert).
         */
        Route::patterns(['artPiece' => '[0-9]+', 'image' => '[0-9]+', 'order' => '[0-9]+', 'faqEntry' => '[0-9]+']);

        // Card-testing bots hammer checkout with stolen cards; cap attempts per IP.
        RateLimiter::for('checkout', fn (Request $request) => Limit::perMinute(10)->by($request->ip()));

        /*
         * The contact form is public: a few messages per visitor, so a bot
         * can't flood the admins' inbox.
         */
        RateLimiter::for('contact', fn (Request $request) => [
            Limit::perMinute(3)->by($request->ip()),
            Limit::perDay(20)->by($request->ip()),
        ]);

        /*
         * Analytics beacons: plenty for real browsing, too few to flood.
         * The chat is public: plenty for a real visitor, not for a script.
         */
        RateLimiter::for('chat', fn (Request $request) => [
            Limit::perMinute(10)->by($request->ip()),
            Limit::perHour(60)->by($request->ip()),
        ]);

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

        /*
         * Outside production, Eloquent mistakes throw instead of passing
         * silently: lazy loading in a loop (an N+1 query), an attribute
         * dropped by create()/fill() because it isn't fillable or is
         * misspelled, and reading a column the query didn't select. In
         * production they'd only be logged noise, so they're off there.
         */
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
