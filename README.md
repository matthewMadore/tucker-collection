# The Tucker Collection

A real online store for a private collection of one-of-a-kind original
animation production art: storyboards and drawings made while shows
like The Simpsons and SpongeBob SquarePants were produced. Live at
https://thetuckercollection.com.

## What's here

| Part              | What it does                                                                                                                                                          | Docs                                                |
| ----------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------- |
| Gallery and admin | Public gallery (filters, sort, piece pages), and the admin pages under `/admin`, built for a phone: pieces, photos, ranking, statuses, About page, messages, activity | [public-gallery.md](docs/project/public-gallery.md) |
| Photos            | Upload, rotate, replace; location data stripped; smaller copies for the gallery                                                                                       | [image-upload.md](docs/project/image-upload.md)     |
| Checkout          | Guest checkout with Stripe, holds so a piece can't sell twice, order emails, shipping and refunds                                                                     | [checkout.md](docs/project/checkout.md)             |
| Chat              | The "Ask" button: the store's FAQ, gallery filter offers, then an AI (Claude Haiku) that sees only public information, within a monthly budget                        | [chat.md](docs/project/chat.md)                     |
| Analytics         | A Python pipeline that turns visits into a star schema and the public Stats page, hourly                                                                              | [analytics/README.md](analytics/README.md)          |
| Database          | Tables, constraints and why                                                                                                                                           | [schema.md](docs/project/schema.md)                 |
| Hosting           | AWS EC2 with Docker, deploys on every push to `main`                                                                                                                  | [deploy.md](docs/project/deploy.md)                 |

## Stack

Laravel 13 (PHP 8.5), Vue 3 + Inertia v3 (TypeScript), PostgreSQL 18,
Python (the analytics pipeline), Claude Haiku via Anthropic's PHP SDK
(the chat), Docker (Laravel Sail locally), AWS EC2, GitHub Actions.

## Setup

Each step below is a real prerequisite for the next, not boilerplate ritual:

    composer install              # installs vendor/, including the sail script itself
    npm install                   # frontend dependencies (Vue, Inertia, Tailwind)
    cp .env.example .env          # .env is gitignored, so this must be created locally
    php artisan key:generate      # Laravel requires a real APP_KEY to run at all
    ./vendor/bin/sail up -d       # starts the app, Postgres, Mailpit and the analytics worker
    ./vendor/bin/sail artisan migrate
    ln -s ../storage/app/public public/storage   # serves uploaded art piece images at /storage
    ./vendor/bin/sail artisan app:create-user    # sign-up is disabled, so logins are created here
    npm run dev
    ./vendor/bin/sail artisan schedule:work      # scheduled jobs: hold expiry, hourly analytics, chat clean-up
    ./vendor/bin/sail artisan queue:work         # sends queued email (order confirmations)

Visit `http://localhost` for the public gallery and `http://localhost/login`
to manage it (the admin pages are under `/admin`). Mailpit (local email
inbox) is at `http://localhost:8025`.

To copy the live site's art, characters and About page to your machine
(never customers, orders or messages): `./scripts/pull-art.sh`.

## Settings worth knowing

- **Selling is off by default** (`SHOP_ENABLED=false`): prices still
  show, but there's no Buy button and checkout is refused. Set
  `SHOP_ENABLED=true` to sell.
- **Payments** use a fake Stripe gateway until `STRIPE_SECRET` is set
  (the card form also needs `STRIPE_KEY`); see
  [Stripe test mode](docs/project/checkout.md#running-locally-with-stripe-test-mode).
- **Shipping** is a flat UPS Ground rate (live UPS rates are set aside on
  the `keep/ups-shipping` branch until there's a UPS business account).
- **The chat's AI step** is off until `ANTHROPIC_API_KEY` is set;
  `CHAT_MONTHLY_BUDGET` caps it (dollars a month, default 5). Without a
  key the chat still answers from the FAQ and offers filters.
- **Photos** have their location (GPS) metadata stripped, which needs the
  PHP `imagick` extension.

## Checks

`composer test` runs Pint, PHPStan at level 10, the Pest suite
(including architecture rules: strict types, final classes, no `mixed`)
and 100% type coverage. `composer ci:check` is what CI runs: those, plus
the front end's lint and formatting (`vp check`) and TypeScript. The analytics project has its own (ruff, mypy, pytest
with coverage); see [analytics/README.md](analytics/README.md). A push to
`main` deploys once they all pass.

## Notes

On an iPhone, open the site in Safari, tap Share, then **Add to Home
Screen**. It opens full screen like an app (see `public/manifest.webmanifest`).

The storage link is relative on purpose. `php artisan storage:link` writes an
absolute path, so a link made on the Mac points at a path the container can't
see (and the reverse), and uploaded images return 403.
