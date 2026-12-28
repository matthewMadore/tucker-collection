<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\FaqEntry;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Inertia\AlwaysProp;
use Inertia\Inertia;
use Inertia\Middleware;

final class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * The same as the page's sharedPageProps type (resources/js/types/
     * global.d.ts). Inertia's own share() (loosely typed) only
     * adds the validation errors, so they're added here directly, keeping
     * every prop's type exact. SharedPropsTest fails if a future Inertia
     * shares anything this doesn't.
     *
     * @return array{errors: AlwaysProp, name: string, shopEnabled: bool, underConstruction: bool, stripeKey: string|null, chatEnabled: Closure(): bool, auth: array{user: User|null}}
     */
    public function share(Request $request): array
    {
        return [
            'errors' => Inertia::always($this->resolveValidationErrors($request)),
            'name' => Config::string('app.name'),
            'shopEnabled' => Config::boolean('shop.enabled'),
            'underConstruction' => Config::boolean('shop.under_construction'),
            /*
             * Stripe's publishable key (public by design) while selling is on:
             * public pages load Stripe.js with it for fraud signals, and the
             * Buy form for payment. Null when selling is off: no Stripe.
             */
            'stripeKey' => $this->stripeKey(),
            // The chat button shows once the store has published an answer.
            'chatEnabled' => fn (): bool => FaqEntry::published()->exists(),
            'auth' => [
                'user' => $request->user(),
            ],
        ];
    }

    private function stripeKey(): ?string
    {
        $key = config('services.stripe.key');

        return Config::boolean('shop.enabled') && is_string($key) && $key !== '' ? $key : null;
    }
}
