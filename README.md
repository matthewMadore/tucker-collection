# Tucker Collection

A storefront for a finite, private collection of Nickelodeon animation
art — original cels, drawings, and production pieces, each one-of-a-kind.

## Stack

Laravel 13, Vue 3 + Inertia, PostgreSQL, Laravel Sail (Docker)

## Setup

Each step below is a real prerequisite for the next, not boilerplate ritual:

    composer install              # installs vendor/, including the sail script itself
    npm install                   # frontend dependencies (Vue, Inertia, Tailwind)
    cp .env.example .env          # .env is gitignored, so this must be created locally
    php artisan key:generate      # Laravel requires a real APP_KEY to run at all
    ./vendor/bin/sail up -d       # starts the app, Postgres, and Mailpit containers
    ./vendor/bin/sail artisan migrate
    ln -s ../storage/app/public public/storage   # serves uploaded art piece images at /storage
    ./vendor/bin/sail artisan app:create-user    # sign-up is disabled, so logins are created here
    npm run dev
    ./vendor/bin/sail artisan schedule:work      # runs scheduled jobs (releases expired checkout holds)
    ./vendor/bin/sail artisan queue:work         # sends queued email (order confirmations)

Visit `http://localhost` for the public gallery and `http://localhost/login` to
manage pieces. Mailpit (local email inbox) is at `http://localhost:8025`.

**Selling is off by default** (`SHOP_ENABLED=false`): the site is a
gallery with no prices or Buy button, and checkout is refused. Set
`SHOP_ENABLED=true` to sell. Uploaded photos have their location (GPS)
metadata stripped, which needs the PHP `imagick` extension on the server.

Payments use a fake Stripe gateway until `STRIPE_SECRET` is set in `.env` (the
card form also needs `STRIPE_KEY`). Shipping is a flat UPS Ground rate (live UPS
rates are set aside on the `keep/ups-shipping` branch until there's a UPS
business account). For Stripe test mode, see
[docs/project/checkout.md](docs/project/checkout.md#running-locally-with-stripe-test-mode).

On an iPhone, open the site in Safari, tap Share, then **Add to Home Screen**.
It opens full screen like an app (see `public/manifest.webmanifest`).

The storage link is relative on purpose. `php artisan storage:link` writes an
absolute path, so a link made on the Mac points at a path the container can't
see (and the reverse), and uploaded images return 403.
