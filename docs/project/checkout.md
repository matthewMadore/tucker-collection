# Feature: Checkout and Payments

Guest checkout for a single piece, ported from the Fable version
(`tucker-collection-fable-archive`) with fewer moving parts. Buyers don't
need an account; the order stores their email.

**Selling is switched off by default** (`SHOP_ENABLED=false`, see
[public-gallery.md](public-gallery.md#behavior)): until it's turned on,
checkout returns 404 and there is no Buy button (prices still show). Everything below describes
the site with selling on.

**Status (2026-11-14):** buyers can check out from a piece's public page:
shipping form, server-quoted flat-rate UPS shipping, total, Stripe card form,
order page. Once paid, the buyer gets a confirmation email with a signed
link to their order, and the owners get a "sold, ship it here" email.
Staff ship and refund orders from the **Sales** page; refunds made in
Stripe's dashboard and bank disputes arrive by webhook. Checkout, the
webhook, hold expiry, shipping, refunds and disputes are verified end to
end in the running app on the fake/flat-rate providers. On the live
site, with Stripe **test** keys, a first purchase succeeded end to end
(2026-12-13: card form → webhook → paid → owners' email); declines,
refunds, disputes, shipping and hold expiry are still to be tried there.
Live UPS rates were built and then set aside until there's a UPS
business account (see [Live UPS rates](#live-ups-rates-set-aside)). See
[Roadmap](#roadmap).

## Checkout call chain

`POST /art/{artPiece}/checkout` with `email` and `shipping_address`. No
login; rate-limited. Returns JSON for the card form (not a page visit).

| #   | Location                                                                           | Responsibility                                                                                                                                                                                                                                                      |
| --- | ---------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| 1   | [routes/web.php:40](../../routes/web.php#L40)                                      | Public route with `throttle:checkout`: 10 attempts per minute per IP ([AppServiceProvider.php:72](../../app/Providers/AppServiceProvider.php#L72)), against card-testing bots.                                                                                      |
| 2   | [CheckoutRequest.php](../../app/Http/Requests/CheckoutRequest.php)                 | Validates email and shipping address. Has no amount field by design.                                                                                                                                                                                                |
| 3   | [CheckoutController.php:25](../../app/Http/Controllers/CheckoutController.php#L25) | Drafts return 404, as on the public piece page.                                                                                                                                                                                                                     |
| 4   | [CheckoutService.php:42](../../app/Services/CheckoutService.php#L42)               | One transaction for steps 5–9: any failure rolls everything back and the piece stays published.                                                                                                                                                                     |
| 5   | [CheckoutService.php:46](../../app/Services/CheckoutService.php#L46)               | **The hold:** `UPDATE art_pieces SET status = 'held', held_until = now() + 20 min WHERE id = ? AND status = 'published'`. 0 rows → 409 "This piece is no longer available."                                                                                         |
| 6   | [CheckoutService.php:61](../../app/Services/CheckoutService.php#L61)               | **Shipping quote** from the `ShippingRateProvider` (the flat rate, below) for this piece and address, on the server.                                                                                                                                                |
| 7   | [CheckoutService.php:63](../../app/Services/CheckoutService.php#L63)               | Pending order: subtotal from the piece row, shipping from the quote, total = both. Plus an order item snapshotting name and price, and a pending shipment recording carrier, service level and quoted rate ([line 78](../../app/Services/CheckoutService.php#L78)). |
| 8   | [CheckoutService.php:84](../../app/Services/CheckoutService.php#L84)               | `PaymentGateway::createIntent($order)`: the amount is the order total.                                                                                                                                                                                              |
| 9   | [CheckoutService.php:86](../../app/Services/CheckoutService.php#L86)               | Pending payment row with the gateway's intent id.                                                                                                                                                                                                                   |
| 10  | Response                                                                           | `201 { subtotal_cents, shipping_cents, total_cents, shipping: { service_level, estimated_days }, client_secret }`: only what the card form uses. The client secret goes to the browser and is never stored.                                                         |

## Webhook call chain: payment succeeded

Stripe calls `POST /stripe/webhook` when a payment completes. The webhook,
not the buyer's browser, decides whether an order is paid: it's signed,
retried by Stripe, and arrives even if the buyer closes the tab.

| #   | Location                                                                                           | Responsibility                                                                                                                                                                                                                                        |
| --- | -------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| 1   | [routes/web.php:45](../../routes/web.php#L45), [bootstrap/app.php:26](../../bootstrap/app.php#L26) | Public route, excluded from CSRF (Stripe can't send a token; the signature replaces it).                                                                                                                                                              |
| 2   | [StripeWebhookController.php:23](../../app/Http/Controllers/StripeWebhookController.php#L23)       | No `STRIPE_WEBHOOK_SECRET` → 500 and log. An empty secret would let anyone sign a fake event.                                                                                                                                                         |
| 3   | [StripeWebhookController.php:30](../../app/Http/Controllers/StripeWebhookController.php#L30)       | `Stripe\Webhook::constructEvent()` checks the HMAC signature and rejects events older than 5 minutes → 400.                                                                                                                                           |
| 4   | [StripeWebhookHandler.php:52](../../app/Services/StripeWebhookHandler.php#L52)                     | One transaction for steps 5–10.                                                                                                                                                                                                                       |
| 5   | [StripeWebhookHandler.php:53](../../app/Services/StripeWebhookHandler.php#L53)                     | Record the event id in `stripe_events_processed`; already there → skip (Stripe delivers at least once).                                                                                                                                               |
| 6   | [StripeWebhookHandler.php:82](../../app/Services/StripeWebhookHandler.php#L82)                     | Payment already succeeded (same outcome under a new event id) → skip; statuses never move backwards.                                                                                                                                                  |
| 7   | [StripeWebhookHandler.php:87](../../app/Services/StripeWebhookHandler.php#L87)                     | Lock the order row. If it's no longer pending (its hold expired and it was cancelled), **refund the payment at Stripe** and log a warning, instead of selling a piece that's back on sale. If the refund fails, the webhook fails and Stripe retries. |
| 8   | [StripeWebhookHandler.php:112](../../app/Services/StripeWebhookHandler.php#L112)                   | Amount or currency differs from the payment → log an error and leave the order unpaid for review.                                                                                                                                                     |
| 9   | [StripeWebhookHandler.php:125](../../app/Services/StripeWebhookHandler.php#L125)                   | Payment → processing → succeeded, order → paid (`placed_at`), piece → sold (`held_until` cleared).                                                                                                                                                    |
| 10  | [StripeWebhookHandler.php:136](../../app/Services/StripeWebhookHandler.php#L136)                   | Queue the buyer's [OrderConfirmed](../../app/Mail/OrderConfirmed.php) and the owners' [OrderReceived](../../app/Mail/OrderReceived.php) emails. See [Order emails](#order-emails-and-the-order-page).                                                 |

Unknown payment intents and event types the app doesn't handle are
acknowledged (200) so Stripe stops retrying; unknown intents are logged.

### Refunds and disputes made outside the app

The same endpoint, ledger and transaction handle three more events. Each
looks up the payment and locks its order row, like the Sales page does,
so a webhook can't interleave with a staff refund or shipment.

| Event                                                                        | What the app does                                                                                                                                                                                                                                                                                                                                                                                   |
| ---------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| [`charge.refunded`](../../app/Services/StripeWebhookHandler.php#L143)        | A **full** refund made in Stripe's dashboard: record it with [OrderService::recordRefund()](../../app/Services/OrderService.php#L77) (order and payment refunded, item voided, piece relisted if unshipped) and email the buyer. Refunds the app made itself, and late-payment refunds of cancelled orders, are already settled and skipped. A **partial** refund is logged, not recorded.          |
| [`charge.dispute.created`](../../app/Services/StripeWebhookHandler.php#L172) | Payment → disputed. The owners get "Payment disputed: piece" with the buyer, amount, reason, the date to respond by, and a link to the dispute in Stripe. Sales shows a **Disputed** badge and hides Mark shipped and Refund (Stripe refuses refunds of disputed charges); the service refuses both too. A dispute on a payment that isn't succeeded (e.g. already refunded) is logged and ignored. |
| [`charge.dispute.closed`](../../app/Services/StripeWebhookHandler.php#L198)  | **Lost:** recorded as a refund (the bank already returned the money, so Stripe isn't called and the buyer isn't emailed). **Won**, or an inquiry closed without a chargeback: payment → succeeded and the order can be shipped again. The owners are emailed the outcome. Ignored unless the payment is disputed.                                                                                   |

Evidence for a dispute (tracking, delivery confirmation) is submitted in
Stripe's dashboard; the app only tracks the outcome. Fable had no
dispute or dashboard-refund handling.

**Differences from Fable:**

- **Recording and applying are one transaction.** Fable inserted the event
  id first, outside the transaction, then applied it in a queued job. If
  applying failed, the id was already recorded, so every retry was skipped
  and the payment was silently lost. Here a failure rolls back both, the
  webhook returns 500, and Stripe's retry applies it.
- **Handled in the request, not a queue.** It's a few queries, well
  within Stripe's timeout, and Stripe's retries give the same failure
  recovery a queue would. Only the emails are queued (see below).
- **Signature check from the Stripe SDK** (`stripe/stripe-php`) instead of
  Fable's hand-written one, and no simulated webhook job: locally, the
  real Stripe test mode and `stripe listen` replace it.

## Buying: the piece page

What a buyer sees on a published piece's public page
([gallery/Show.vue:121](../../resources/js/pages/gallery/Show.vue#L121)).
Held and sold pieces show "reserved by another buyer" / "sold" instead.

| #   | Location                                                                           | What happens                                                                                                                                                                                                                                                                                                                                                                                                                                                                   |
| --- | ---------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| 1   | [BuyArtPiece.vue](../../resources/js/components/BuyArtPiece.vue)                   | **Buy this piece · $price** opens a shipping form (US addresses only, for now). Fields carry `autocomplete`/`inputmode` hints, so iPhone autofill and the numeric keypad work.                                                                                                                                                                                                                                                                                                 |
| 2   | [BuyArtPiece.vue:86](../../resources/js/components/BuyArtPiece.vue#L86)            | **Continue to payment** posts to checkout with Inertia's `useHttp`. Validation errors (422) appear under their fields. Any other failure, such as 409 "no longer available" or 429, is shown as a message, and the page reloads the piece's status ([line 90](../../resources/js/components/BuyArtPiece.vue#L90)), so a buyer who lost the race sees "reserved by another buyer".                                                                                              |
| 3   | Same component                                                                     | Shows piece + UPS shipping (service and days) = total, and "reserved for you for 20 minutes".                                                                                                                                                                                                                                                                                                                                                                                  |
| 4   | [BuyArtPiece.vue:108](../../resources/js/components/BuyArtPiece.vue#L108)          | Loads Stripe.js with the **publishable** key (`STRIPE_KEY`, shared with every page while selling is on by [HandleInertiaRequests](../../app/Http/Middleware/HandleInertiaRequests.php); usually already loaded: see [Stripe.js loading](#stripejs-loading); the secret key never reaches the browser) and mounts Stripe's Payment Element with the client secret. Without `STRIPE_KEY` it says card payments aren't set up, so the flow can be tried locally up to this point. |
| 5   | [BuyArtPiece.vue:128](../../resources/js/components/BuyArtPiece.vue#L128)          | **Pay $total** calls `stripe.confirmPayment()`. A declined card shows Stripe's message and the buyer can try another card while the hold lasts. On success Stripe redirects to `/checkout/complete`.                                                                                                                                                                                                                                                                           |
| 6   | [CheckoutController.php:50](../../app/Http/Controllers/CheckoutController.php#L50) | Stripe's return link: looks the order up by the PaymentIntent id and redirects to the signed order page, which shows **our** order status ("Payment processing" until the webhook lands, then "Thank you!"). Stripe's `redirect_status` query parameter is ignored: only the webhook marks orders paid.                                                                                                                                                                        |

**Card payments need both Stripe keys:** `STRIPE_KEY` (publishable, for the
browser) and `STRIPE_SECRET` (for the server). With only the publishable
key, the fake gateway's client secret can't be used by Stripe.js.

## Order emails and the order page

Both emails are Markdown mailables (views in
[resources/views/mail/](../../resources/views/mail/)), queued by the
webhook with `afterCommit()`: they're only sent once the payment
transaction commits, so a rolled-back payment never emails, and a mail
outage can't roll back a payment. **A queue worker must be running**
(`composer run dev` starts one; production needs `queue:work`).

| Email                                               | To                  | Contains                                                                        |
| --------------------------------------------------- | ------------------- | ------------------------------------------------------------------------------- |
| [OrderConfirmed](../../app/Mail/OrderConfirmed.php) | the buyer           | piece, total, ship-to address, **View your order** link                         |
| [OrderReceived](../../app/Mail/OrderReceived.php)   | every user (owners) | piece, total and shipping paid, ship-to address, buyer email, link to the piece |

Stripe also emails its own card receipt (`receipt_email`).

Call chain for the buyer's link:

| #   | Location                                                              | Responsibility                                                                                                                                                                     |
| --- | --------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| 1   | [Order.php:75](../../app/Models/Order.php#L75)                        | `viewUrl()` builds `URL::signedRoute('orders.show', $order)`: the URL plus an HMAC signature made with `APP_KEY`. No expiry, so the link in the email keeps working.               |
| 2   | [routes/web.php:44](../../routes/web.php#L44)                         | `GET /orders/{order}` with the `signed` middleware: a missing signature, or a link edited to another order's id, → 403. Buyers have no accounts, so the signature is their access. |
| 3   | [OrderController.php](../../app/Http/Controllers/OrderController.php) | Renders [gallery/Order.vue](../../resources/js/pages/gallery/Order.vue): status heading, piece, shipping, total, ship-to address.                                                  |

Stripe's return link (`/checkout/complete`) redirects to the same page,
so there's one order page instead of a confirmation page and an order
page. Fable sent a plain-text email with no link and no owner email.

## Sales: shipping and refunds

Staff open **Sales** in the header (phone menu too). Each paid order shows
the piece, total, ship-to address, buyer email and quoted service, with
**Mark shipped** (UPS tracking number) and **Refund** when allowed.
Pending and cancelled checkouts aren't sales and aren't listed.

| #   | Location                                                              | Responsibility                                                                                                                                                                                                                                                                                               |
| --- | --------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| 1   | [routes/web.php:76](../../routes/web.php#L76)                         | `GET /admin/sales`, `POST /admin/sales/{order}/ship`, `POST /admin/sales/{order}/refund`, inside the `auth` + `verified` group.                                                                                                                                                                              |
| 2   | [SalesController.php](../../app/Http/Controllers/SalesController.php) | Lists sales with `can_ship`/`can_refund` from the order state machine. A refused move (a second click, or another person already acted) becomes an error toast, not an error page.                                                                                                                           |
| 3   | [ShipOrderRequest.php](../../app/Http/Requests/ShipOrderRequest.php)  | Tracking number: required, letters and digits only, up to 35 characters.                                                                                                                                                                                                                                     |
| 4   | [OrderService.php:30](../../app/Services/OrderService.php#L30)        | **Ship:** lock the order row, paid → fulfilled, shipment gets the tracking number and `label_created`, queue the buyer's "shipped" email with a UPS tracking link.                                                                                                                                           |
| 5   | [OrderService.php:52](../../app/Services/OrderService.php#L52)        | **Refund:** lock the order row, refuse if the payment is disputed, order → refunded, payment → refunded. The order item is voided either way (the order is closed). Unshipped: the piece goes back on sale. Shipped: the piece stays sold until it's returned; staff then relist it with the status buttons. |
| 6   | [OrderService.php:63](../../app/Services/OrderService.php#L63)        | Call Stripe last, after every state check passed. If Stripe fails, the whole refund rolls back. Queue the buyer's "refunded" email.                                                                                                                                                                          |

The buyer's [order page](#order-emails-and-the-order-page) shows the
tracking number with a UPS link once shipped. Both emails come from
[OrderUpdated](../../app/Mail/OrderUpdated.php), whose subject is fixed
when it's queued, so a "shipped" email still says shipped if the order is
refunded before the queue sends it.

**Differences from Fable:** Fable's refund changed the database but never
called Stripe, so the buyer was never paid back. It also didn't void the
order item, so a relisted piece couldn't be bought again (the "one live
item per piece" index would block it). No audit log yet: the order,
payment and shipment rows record the outcome.

## Hold expiry

A checkout holds the piece for 20 minutes
([`CheckoutService::HOLD_MINUTES`](../../app/Services/CheckoutService.php)).
If the buyer doesn't pay in time, the piece goes back on sale.

| #   | Location                                                                                           | Responsibility                                                                                                                                                                                                             |
| --- | -------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| 1   | [routes/console.php:8](../../routes/console.php#L8)                                                | Laravel's scheduler runs `app:release-expired-holds` every minute (no overlapping runs).                                                                                                                                   |
| 2   | [ReleaseExpiredHoldsCommand.php:28](../../app/Console/Commands/ReleaseExpiredHoldsCommand.php#L28) | Finds pending orders with a live item whose piece is `held` with `held_until` in the past. Manual holds have no `held_until`, so they never expire.                                                                        |
| 3   | [CheckoutService.php:107](../../app/Services/CheckoutService.php#L107)                             | **Cancel the payment at Stripe first**, so the buyer can't pay for a piece that's back on sale. If Stripe refuses (the payment already went through), it throws and nothing changes; the webhook will mark the order paid. |
| 4   | [CheckoutService.php:112](../../app/Services/CheckoutService.php#L112)                             | Lock the order row so a webhook can't interleave; skip it if it's no longer pending.                                                                                                                                       |
| 5   | [CheckoutService.php:118](../../app/Services/CheckoutService.php#L118)                             | Order → cancelled, payment → failed, item voided, piece → published (`held_until` cleared).                                                                                                                                |
| 6   | [ReleaseExpiredHoldsCommand.php:42](../../app/Console/Commands/ReleaseExpiredHoldsCommand.php#L42) | A failure on one order is reported and the rest are still released.                                                                                                                                                        |

**The scheduler must be running** for holds to expire: locally
`./vendor/bin/sail artisan schedule:work`; in production, the host's
scheduler (one cron entry or the platform's scheduler setting).

**Differences from Fable:** Fable released the piece but never cancelled
the Stripe payment (the buyer could still pay for a piece back on sale),
left the payment `pending`, and had no locking between expiry and the
webhook.

**Declined cards don't release the hold.** Stripe sends
`payment_intent.payment_failed` when a card is declined, but the buyer can
retry with another card on the same payment. Releasing on the first
decline would let someone else take the piece while they retype it, so the
hold stays until it expires. Card-testing bots are limited by the
checkout rate limit instead.

## Fraud and correctness controls

| Control                                        | Where                                                                                                        | Proven by                                      |
| ---------------------------------------------- | ------------------------------------------------------------------------------------------------------------ | ---------------------------------------------- |
| A piece can't be sold twice                    | Conditional UPDATE (the hold) + partial unique index on live order items                                     | `ConcurrentCheckoutTest`, `CheckoutSchemaTest` |
| Price can't be tampered with                   | Request has no amount; service reads the piece row                                                           | `CheckoutTest`                                 |
| Card-testing bots are slowed down              | `throttle:checkout`, 10/min per IP                                                                           | `CheckoutTest`                                 |
| Partial failures leave no half-made order      | Single DB transaction around hold, order, and gateway call                                                   | `CheckoutTest` (gateway throws)                |
| Drafts aren't discoverable                     | 404 for non-public pieces                                                                                    | `CheckoutTest`                                 |
| Forged "payment succeeded" calls are rejected  | SDK signature check; webhook refused if no secret is configured                                              | `StripeWebhookTest`                            |
| Captured webhooks can't be replayed later      | Signature timestamp older than 5 minutes is rejected                                                         | `StripeWebhookTest`                            |
| Disputed payments can't be refunded or shipped | Payment state `disputed`; Sales hides both actions and `OrderService` refuses them                           | `SalesTest`                                    |
| Each Stripe event is applied once              | `stripe_events_processed` ledger, in the same transaction as the changes                                     | `StripeWebhookTest`                            |
| Paid amount must match the order               | Amount + currency check before marking paid                                                                  | `StripeWebhookTest`                            |
| Unpaid holds don't block a piece forever       | Scheduled expiry after 20 minutes                                                                            | `HoldExpiryTest`                               |
| No payment for a piece that's back on sale     | Expiry cancels the Stripe payment before releasing; order row locks; late payments refunded automatically    | `HoldExpiryTest`, `StripeWebhookTest`          |
| A payment is refunded at most once             | Order row lock + state machine; Stripe idempotency key `refund-{intent}`; "already refunded" treated as done | `SalesTest`, `StripePaymentGatewayTest`        |
| Illegal status changes are impossible          | Enum state machines + `transitionTo()`, CHECK constraints                                                    | `StatusTransitionsTest`, `CheckoutSchemaTest`  |
| Stripe's fraud signals cover the whole visit   | Stripe.js on every public page while selling is on (see below)                                               | `GalleryTest`                                  |

### Before going live (Stripe dashboard, no code)

- The webhook endpoint's API version should match the code's (the PHP
  library pins `2026-10-28.endive`), so events arrive in the shape the
  handler expects.
- Use a **restricted key** (`rk_...`) with only PaymentIntents and Refunds
  write access instead of the full secret key, and **roll the keys** just
  before switching to live.
- Set a **statement descriptor** buyers will recognise (5–22 characters,
  e.g. TUCKER COLLECTION): unfamiliar charges become disputes.
- Run the failure paths in test mode on the live site: a declined card,
  3D Secure, a refund, a test dispute.

### Stripe.js loading

Stripe asks for Stripe.js on every page of a shop: as visitors browse it
collects the fraud signals its Radar model uses (Stripe's largest single
fraud-model input, about 36% by its own estimate). It's also big (~310 KB
to download, 1.25 MB of JavaScript to run), so
[lib/stripe.ts](../../resources/js/lib/stripe.ts) loads it **after the
page has finished loading**, when the browser is idle, on every public
page ([PublicLayout](../../resources/js/layouts/PublicLayout.vue)), and
the Buy form reuses that copy. It uses `@stripe/stripe-js/pure`: the
plain import starts the download the moment it's imported, which used
to load Stripe on every piece page even with selling off. With selling
off (or no `STRIPE_KEY`), pages get no key and Stripe.js never loads.
The trade: Stripe misses the first second or two of a visit, and every
visitor downloads it in the background while selling is on.

## The payment gateway seam

[PaymentGateway](../../app/Contracts/PaymentGateway.php) is the only
interface the app uses to talk to Stripe: `createIntent()`,
`cancelIntent()` and `refund()`. Gateways return a
[PaymentIntent](../../app/Gateways/PaymentIntent.php) (id + client secret),
so no Stripe SDK type leaks into the app.

| Gateway                                                                     | Used when                                                                                            | Behavior                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                      |
| --------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| [StripePaymentGateway](../../app/Gateways/StripePaymentGateway.php)         | `STRIPE_SECRET` is set ([AppServiceProvider.php:37](../../app/Providers/AppServiceProvider.php#L37)) | Creates a card-only PaymentIntent (Apple Pay and Google Pay included; no methods that take days to settle, which would outlive the 20-minute hold) for the order total with `order_id` metadata and `receipt_email` (Stripe emails the buyer a receipt). Sends an idempotency key per order ([line 32](../../app/Gateways/StripePaymentGateway.php#L32)), so a retried request can't create a second payment. `cancelIntent()` treats "already cancelled" as success and throws on anything else, such as "already succeeded" ([line 45](../../app/Gateways/StripePaymentGateway.php#L45)), which keeps the hold. `refund()` refunds in full with an idempotency key per payment and treats "already refunded" as success, since Stripe forgets idempotency keys after 24 hours ([line 51](../../app/Gateways/StripePaymentGateway.php#L51)). |
| [FakeStripePaymentGateway](../../app/Gateways/FakeStripePaymentGateway.php) | `STRIPE_SECRET` is empty                                                                             | Returns fake ids; cancelling and refunding do nothing. Local development works without a Stripe account.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                      |

`phpunit.xml` forces `STRIPE_SECRET` to empty, so the test suite never
calls Stripe, even when `.env` has real keys.

## Shipping rates

[ShippingRateProvider](../../app/Contracts/ShippingRateProvider.php) is the
seam to the carrier, like `PaymentGateway` is to Stripe. Checkout asks it
for a quote on the server, so the shipping cost (like the price) can't be
set by the browser. It receives the whole art piece, not just its price,
because real carrier rates need the package's size and weight.

[FlatRateShippingProvider](../../app/Gateways/FlatRateShippingProvider.php)
charges $45 UPS Ground (signature required) plus $5 of declared-value
insurance per full $1,000 of the piece's price, 5 days. Labels are bought
by hand (at a UPS store or ups.com), so no carrier account is needed, and
the tracking number is entered on the Sales page.

### Live UPS rates (set aside)

Live quotes from UPS's Rating API were built and tested (with faked HTTP),
then removed because they need a UPS business account, which means a
Social Security number or an EIN for the shop. The code is kept on the
**`keep/ups-shipping`** branch: `UpsShippingRateProvider` (live Ground
rate, signature required, declared value, negotiated rates, a cached OAuth
token, and the flat rate as fallback when UPS fails), its tests, its
`config/services.php` settings and the `UPS_*` variables. To bring it
back:

```bash
git checkout keep/ups-shipping -- \
    app/Gateways/UpsShippingRateProvider.php \
    tests/Feature/UpsShippingRateProviderTest.php
```

then restore the `ups` block in `config/services.php`, the `UPS_*` lines
in `.env.example` and `UPS_CLIENT_ID` (empty) in `phpunit.xml`, and bind
it in `AppServiceProvider` when `UPS_CLIENT_ID` is set (all as on that
branch), and run its tests. That branch's `docs/project/checkout.md`
has its setup and the open questions about UPS's API spec.

**Differences from Fable:** Fable had a shipping-quote endpoint but its
checkout always set `shipping_cents = 0`, so shipping was never charged,
and it had no real UPS client, only a fake one. Here the quote is part of
checkout and included in the payment amount, and there is no separate
quote endpoint.

## Running locally with Stripe test mode

Test mode uses fake cards and never moves money.

1. Create a Stripe account; in the dashboard, switch to **Test mode** and
   copy the secret key (`sk_test_...`) into `.env` as `STRIPE_SECRET`.
2. Install the Stripe CLI (`brew install stripe/stripe-cli/stripe`), run
   `stripe login`, then forward webhooks to the app:
   `stripe listen --forward-to localhost/stripe/webhook`. It prints a
   signing secret (`whsec_...`): put it in `.env` as
   `STRIPE_WEBHOOK_SECRET`.
3. Keep `./vendor/bin/sail artisan schedule:work` running so expired holds
   are released.

Also set `STRIPE_KEY` (the publishable `pk_test_...` key) so the card
form appears, and keep a queue worker running for the order emails
(they arrive in Mailpit at `http://localhost:8025`).

In production, the webhook signing secret comes from the endpoint added
in the Stripe dashboard (Developers → Webhooks) instead of `stripe listen`.
Subscribe that endpoint to `payment_intent.succeeded`, `charge.refunded`,
`charge.dispute.created` and `charge.dispute.closed`. To try a dispute in
test mode, pay with card `4000 0000 0000 0259`.

## Tests

- Refunds and disputes from Stripe:
  [StripeWebhookTest.php](../../tests/Feature/StripeWebhookTest.php)
  (paid through the real success webhook first): a dashboard refund is
  recorded, relists the piece and emails the buyer without calling Stripe;
  the event for the app's own refund changes nothing; a partial refund is
  only logged; a dispute marks the payment disputed and emails the owners
  the deadline; a dispute on a refunded payment is ignored; won and
  inquiry-closed disputes restore the payment; a lost dispute records a
  refund without refunding again or emailing the buyer; a close without an
  open dispute is ignored. [SalesTest.php](../../tests/Feature/SalesTest.php)
  checks disputed orders show the flag and can't be shipped or refunded;
  [OrderEmailsTest.php](../../tests/Feature/OrderEmailsTest.php) checks
  the dispute email's reason, deadline, link and outcomes, and that it
  waits for the transaction. Each check was removed in turn to confirm a
  test fails. In a browser: signed webhooks for a dispute (opened, won,
  then a second one lost) and a dashboard refund update the Sales page,
  relist pieces and send exactly the expected emails.

- Sales: [SalesTest.php](../../tests/Feature/SalesTest.php): guests are
  sent to login; the list shows only paid orders, newest first, with what
  can be done; shipping saves the tracking number and emails the buyer;
  bad tracking numbers are rejected; shipped or refunded orders can't be
  shipped; an unshipped refund calls Stripe, voids the item and relists
  the piece, which can then be bought again; a shipped refund keeps the
  piece sold; refunded, pending and cancelled orders can't be refunded and
  Stripe isn't called; if Stripe refuses, nothing changes.
  [StripePaymentGatewayTest.php](../../tests/Feature/StripePaymentGatewayTest.php)
  checks the refund request, idempotency key and "already refunded".
  Each protection (Stripe call, its position after the state checks,
  voiding, keeping shipped pieces sold, the idempotency fallback, the
  queued subject, `afterCommit()`, the late-payment refund, tracking
  validation, the open-order lock) was removed in turn to confirm a test
  fails. [ArtPieceStatusUpdateTest.php](../../tests/Feature/ArtPieceStatusUpdateTest.php)
  checks the status buttons can't move a piece with an open order. In a browser
  (iPhone, then desktop): Sales from the phone menu, a bad tracking number
  is refused, shipping updates the card and the buyer's page shows the UPS
  link, cancelling the refund confirm does nothing, refunds relist or keep
  the piece as expected, and the queue sends exactly the three buyer
  emails.

- Order emails and page:
  [OrderEmailsTest.php](../../tests/Feature/OrderEmailsTest.php) renders
  both emails (piece, totals, address, links; buyer-typed text is
  escaped) and proves they aren't sent if the payment transaction rolls
  back; [OrderPageTest.php](../../tests/Feature/OrderPageTest.php): the
  signed link shows the order, an unsigned link or one edited to another
  order → 403; [StripeWebhookTest.php](../../tests/Feature/StripeWebhookTest.php)
  checks both emails are queued once on payment, to the buyer and every
  owner, and never for redelivered, mismatched, late or rejected events.
  Removing `afterCommit()` or the `signed` middleware fails these tests.
  In a browser: the webhook is delivered, the queue worker sends exactly
  two emails to Mailpit, and the buyer's **View your order** link opens
  "Thank you!" with the total and address on an iPhone.

- Buy flow: [CheckoutTest.php](../../tests/Feature/CheckoutTest.php)
  covers Stripe's return link (redirects to the signed order page;
  unknown payments → 404), and
  [GalleryTest.php](../../tests/Feature/GalleryTest.php) checks the piece
  page passes the publishable key and never the secret key. In a browser
  (iPhone and desktop): two buyers compete for one piece; the first sees
  $100 + $45 = $145 and is reserved, the second is told it's no longer
  available and the Buy button disappears; the return link lands on the
  order page showing "Payment processing" even when Stripe's redirect
  claims success.

- [CheckoutTest.php](../../tests/Feature/CheckoutTest.php) also covers
  shipping: the total is price + quoted shipping, a pending shipment
  records the quote, a request can't set the shipping cost, and the flat
  rate's insurance rule ($5 per full $1,000).

- [StripePaymentGatewayTest.php](../../tests/Feature/StripePaymentGatewayTest.php):
  runs the real Stripe SDK over a recording HTTP client. Creating a
  payment sends the total, currency, metadata, receipt email and
  idempotency key; cancelling hits the cancel endpoint; an already
  cancelled payment is fine; an already succeeded one throws; the real
  gateway is used only when a secret key is set.

- [HoldExpiryTest.php](../../tests/Feature/HoldExpiryTest.php): an
  expired hold cancels the payment at Stripe, cancels the order, fails the
  payment, voids the item and republishes the piece; unexpired and manual
  holds are left alone; if Stripe refuses to cancel, that hold is kept and
  the others are still released; the command is scheduled every minute.

- [StripeWebhookTest.php](../../tests/Feature/StripeWebhookTest.php):
  success marks payment/order/piece; wrong-secret, unsigned and
  5-minute-old signatures → 400; no configured secret → 500; a redelivered
  event applies once; a second success event can't change a paid order;
  amount or currency mismatch is flagged, not paid; unknown intents and
  event types are acknowledged; a failed attempt records nothing and the
  retry succeeds; a payment landing after its order was cancelled is
  refunded, not sold, and if that refund fails the webhook fails so
  Stripe retries. Each protection was removed in turn to confirm its test
  fails without it.

- [CheckoutTest.php](../../tests/Feature/CheckoutTest.php): guest
  checkout creates the hold (20 min), order, item snapshot and payment;
  client-supplied amounts are ignored; held/sold pieces → 409 with no
  order; drafts → 404; validation; gateway failure rolls back; 429 after
  10 attempts.
- [ConcurrentCheckoutTest.php](../../tests/Integration/ConcurrentCheckoutTest.php):
  two separate PHP processes run the real `CheckoutService` against
  Postgres at the same instant; exactly one wins. It lives in the
  `Integration` suite, which uses `DatabaseTruncation` instead of
  `RefreshDatabase`: each process needs committed data, and
  RefreshDatabase keeps a test's data in an uncommitted transaction.
  Verified to fail if the hold is replaced with a read-then-update.

## Roadmap

The payment port from Fable is complete. Next candidates:

- **UPS tracking sync:** pull delivery status from UPS so shipments move
  past `label_created` and orders reach `delivered`.
- **Live Stripe:** try declines, refunds, disputes, shipping and hold
  expiry in test mode on the live site, then Gina verifies the Stripe
  account and the keys switch to live.
- **Real email** (Amazon SES, see [deploy.md](deploy.md#email-amazon-ses)), so buyers and owners actually receive the
  order emails (the server logs them for now).

## Known gaps

- **Only one live test-mode payment so far:** a successful `4242…`
  card. Still to try on the live site: `4000 0000 0000 0002` (decline)
  and `4000 0027 6000 3184` (3D Secure), plus refunds and disputes.
- **Emails say "Laravel":** the sender name, header logo and sign-off
  come from `APP_NAME` and Laravel's default mail theme until branding is
  set.
- **Anyone with the return link sees the order page:** the PaymentIntent
  id in `/checkout/complete?payment_intent=...` leads to the order page
  (address included). Those ids are random and only appear in the
  buyer's own browser, so this matches the signed link's exposure.
- **Late payments keep a `failed` payment row:** the webhook refunds
  them at Stripe and logs a warning, but `failed` is terminal in the
  payment state machine, so the row doesn't show `refunded`.
- **Partial refunds aren't tracked:** a partial refund in Stripe's
  dashboard is logged; the order stays paid.
- **No UPS tracking sync:** shipments stop at `label_created`; orders
  never reach `delivered` and `shipments.last_carrier_sync_at` is unused
  until tracking is pulled from UPS.
- **US shipping only (a decision):** the form sends `country: US` and
  the server refuses any other country ("We only ship within the United
  States."). Overseas shipping would add customs forms, import VAT for
  buyers and harder insurance; reopening it needs a country field and
  UPS international services.
- **Buy section placement on phones:** on pieces with many photos it sits
  below all the thumbnails, so buyers scroll to find it.
- **Flat-rate shipping only:** live UPS rates wait for a UPS business
  account (the code is on the `keep/ups-shipping` branch).
