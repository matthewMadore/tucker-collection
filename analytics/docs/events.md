# Events: what the store records

Status: **built (2026-12-26) and running hourly in production**. This is the contract between the store (Laravel,
which writes events) and the pipeline (Python, which reads them). Change
both sides in the same commit, and bump `schema_version` when a field
changes meaning.

## The events table

`public.events`, owned by Laravel's migrations. Append-only: rows are
never updated. The pipeline reads it; nothing else does.

| Column           | Type                | Notes                                                                                                                       |
| ---------------- | ------------------- | --------------------------------------------------------------------------------------------------------------------------- |
| `id`             | bigint, primary key | Increasing; the pipeline's watermark.                                                                                       |
| `event_uuid`     | uuid, unique        | Made by the sender, so a retried beacon is stored once.                                                                     |
| `schema_version` | smallint            | Starts at 1.                                                                                                                |
| `event_type`     | text                | One of the types below.                                                                                                     |
| `occurred_at`    | timestamptz         | When the server received it (the browser's clock isn't trusted).                                                            |
| `visitor_id`     | uuid                | Random, made in the browser and kept in localStorage. Not linked to any account, email or order.                            |
| `path`           | text                | The page's path without its query string, for example `/art/12`.                                                            |
| `art_piece_id`   | bigint, null        | The piece, when the event is about one.                                                                                     |
| `image_id`       | bigint, null        | The photo, for `photo_view`.                                                                                                |
| `image_position` | smallint, null      | Its position among the piece's photos (0 is the cover), stored because photos can be reordered later.                       |
| `filter`         | text, null          | For `filter_used`: `all`, a series slug, `character:<slug>`, `scenes` or `sold`.                                            |
| `referrer_host`  | text, null          | Only the host, for example `www.ebay.com`; null for direct visits and for links within the site.                            |
| `device_class`   | text                | `mobile`, `tablet` or `desktop`, worked out from the user agent when the event arrives. The user agent itself isn't stored. |
| `is_bot`         | boolean             | True when the user agent matches a known crawler. Kept (not dropped) so bot traffic can be counted.                         |

## Event types

| `event_type`   | Sent from                    | When                                                                                     | Extra fields                                 |
| -------------- | ---------------------------- | ---------------------------------------------------------------------------------------- | -------------------------------------------- |
| `page_view`    | browser                      | A public page is shown (including Inertia navigations).                                  | `art_piece_id` on a piece page               |
| `photo_view`   | browser                      | A visitor opens a photo on a piece page (clicks a thumbnail).                            | `art_piece_id`, `image_id`, `image_position` |
| `filter_used`  | browser                      | A visitor picks an item in the Filter menu, or taps the chat's "Show ... pieces" button. | `filter`                                     |
| `ask_clicked`  | browser                      | A visitor clicks **Ask about this piece**.                                               | `art_piece_id`                               |
| `contact_sent` | server (`ContactController`) | A contact message is saved.                                                              | `art_piece_id` if it was about one           |

Purchases aren't events. The pipeline reads them from `orders` and
`order_items`, which are the source of truth for money.

## Collection rules

- **Browser events** go to `POST /events` with `navigator.sendBeacon`,
  so they're sent even when the visitor leaves the page.
- The collector validates every field against this contract and rejects
  anything else (unknown types, unknown pieces, long strings).
- **Rate limit:** per visitor and per IP, generous enough for real
  browsing, low enough to stop flooding.
- **Logged-in admins aren't recorded**, so Gina's own browsing doesn't
  count.
- **Duplicates:** `event_uuid` is unique, so a retried beacon is stored
  once. Double-fires from the page (the same event twice within a couple
  of seconds) are removed later by the pipeline, not at collection.

## Privacy

- No IP addresses, user agents, names, emails or order details are
  stored in `events`. The IP is used only, in memory, for rate limiting.
- `visitor_id` is random and lives only in the visitor's browser; it's
  never joined to accounts, orders or contact messages.
- Referrers are reduced to their host, so search terms and tracking
  parameters in a referring URL aren't kept.
- Nothing is shared with third parties; there are no tracking cookies or
  scripts from other companies.
- The public Stats page shows only totals, never individual visits or
  visitors. Totals are shown as they are, however small.
- Raw events will be deleted after about 13 months, once summarized (a
  later phase).
