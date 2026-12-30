# Art Piece Schema — Design Notes

## Diagram: application tables

These are the tables the app's own features use. GitHub and VS Code's
Markdown preview render Mermaid blocks as diagrams.

```mermaid
erDiagram
    art_pieces ||--o{ art_piece_images : "has many (ON DELETE CASCADE)"
    art_pieces ||--o{ art_piece_character : "shows"
    characters ||--o{ art_piece_character : "appears in"
    art_pieces ||--o{ order_items : "sold as (at most one live)"
    orders ||--|{ order_items : "contains"
    orders ||--o| payments : "paid by"
    orders ||--o| shipments : "shipped as"
    faq_entries ||--o{ chat_questions : "answered (ON DELETE SET NULL)"
    art_pieces ||--o{ chat_questions : "asked about (ON DELETE SET NULL)"

    art_pieces {
        bigint id PK
        varchar name "NOT NULL"
        text description "NOT NULL, default ''"
        text extended_description "NOT NULL, default ''"
        bigint series_id FK "nullable, ON DELETE SET NULL"
        int gallery_position UK "nullable, CHECK > 0, the admin's rank"
        boolean is_scene "default false"
        bigint price_cents "NOT NULL, CHECK > 0"
        char currency "default USD"
        varchar status "default 'draft', CHECK in (draft, published, held, sold)"
        timestamptz held_until "checkout hold expiry, null for manual holds"
        timestamp created_at
        timestamp updated_at
    }

    art_piece_images {
        bigint id PK
        bigint art_piece_id FK "NOT NULL"
        text path "file path on the public disk, e.g. art-pieces/abc.jpg"
        integer position "default 0, display order"
        timestamp created_at
        timestamp updated_at
    }

    orders {
        bigint id PK
        varchar buyer_email "guest checkout, no user account"
        varchar status "CHECK in (pending, paid, fulfilled, delivered, cancelled, refunded)"
        bigint subtotal_cents "CHECK >= 0"
        bigint shipping_cents "CHECK >= 0"
        bigint total_cents "CHECK >= 0"
        char currency
        jsonb shipping_address
        timestamptz placed_at
    }

    order_items {
        bigint id PK
        bigint order_id FK "ON DELETE RESTRICT"
        bigint art_piece_id FK "ON DELETE RESTRICT"
        varchar name_snapshot "copied at purchase"
        bigint price_cents_snapshot "copied at purchase"
        timestamptz voided_at "set when the order is cancelled"
    }

    payments {
        bigint id PK
        bigint order_id FK
        varchar stripe_payment_intent_id "UNIQUE"
        varchar stripe_event_id "last event that moved the status"
        varchar status "CHECK in (pending, processing, succeeded, failed, refunded, disputed)"
        bigint amount_cents "CHECK >= 0"
        char currency
    }

    shipments {
        bigint id PK
        bigint order_id FK
        varchar carrier "default ups"
        varchar tracking_number
        varchar status "CHECK in (pending, label_created, in_transit, delivered, exception)"
        bigint quoted_rate_cents
    }

    stripe_events_processed {
        varchar stripe_event_id PK "webhook idempotency ledger"
        varchar type
        timestamptz processed_at
    }

    faq_entries {
        bigint id PK
        varchar question
        text answer "'' for an unanswered draft"
        varchar keywords "default ''"
        boolean is_published "default false"
        tsvector search "generated from question and keywords"
    }

    chat_questions {
        bigint id PK
        text question "emails and long numbers masked"
        text answer "nullable"
        varchar source "faq, filter, ai or store"
        bigint faq_entry_id FK "nullable"
        bigint art_piece_id FK "nullable"
        timestamptz created_at "deleted after 90 days"
    }

    chat_ai_calls {
        bigint id PK
        int input_tokens
        int output_tokens
        int cost_microdollars "for the monthly budget"
        boolean answered
        timestamptz created_at
    }
```

Also application tables, not drawn: `series`,
`art_piece_view_counts` (below), `contact_messages`, `site_pages`,
`audit_entries`, and the analytics collector's `events`. The analytics
pipeline's own tables live in the `analytics` schema
([data-model.md](../../analytics/docs/data-model.md)).

`users` are only the people who manage the site, so they aren't linked
to these tables. Buyers check out as guests; an order stores
`buyer_email` instead of a user id.

### Checkout tables: what the database guarantees

Ported from the Fable version, with `user_id` replaced by `buyer_email`.

- **A piece sells once.** A partial unique index,
  `order_items (art_piece_id) WHERE voided_at IS NULL`, allows at most one
  live order item per piece even if two checkouts race past the app code.
  Cancelling an order voids its items, which frees the piece.
- **A Stripe payment is recorded once.** `stripe_payment_intent_id` is
  unique.
- **A webhook event is handled once.** `stripe_events_processed` has the
  event id as its primary key. The webhook handler inserts it in the same
  transaction as the changes the event makes, and skips the event if the
  id was already there. If applying the event fails, the insert rolls back
  too, so Stripe's retry runs it again (see
  [checkout.md](checkout.md#webhook-call-chain-payment-succeeded)).
- **Statuses are valid.** Each status column has a CHECK constraint that
  mirrors its PHP enum; the enums also define which status changes are
  allowed (see [public-gallery.md](public-gallery.md#key-decisions)).
- **Shipping is quoted at checkout.** Checkout writes a pending `shipments`
  row with the carrier, service level and quoted rate; the order's
  `shipping_cents` and `total_cents` include that rate.
- **History is kept.** Foreign keys from order data are `RESTRICT`, so a
  piece or order with sales history can't be deleted out from under it,
  and items keep a snapshot of the name and price paid.

## Diagram: framework tables

These are the starter kit / Laravel tables, used for auth, sessions,
cache and queues. They are listed so the whole database is documented
in one place.

```mermaid
erDiagram
    users ||--o{ sessions : "user_id (nullable, no FK constraint)"
    users ||--o| password_reset_tokens : "matched by email"

    users {
        bigint id PK
        varchar name
        varchar email UK
        timestamp email_verified_at "nullable"
        varchar password
        text two_factor_secret "nullable"
        text two_factor_recovery_codes "nullable"
        timestamp two_factor_confirmed_at "nullable"
        varchar remember_token "nullable"
        timestamp created_at
        timestamp updated_at
    }

    sessions {
        varchar id PK
        bigint user_id "nullable, indexed"
        varchar ip_address "nullable"
        text user_agent "nullable"
        text payload
        integer last_activity "indexed"
    }

    password_reset_tokens {
        varchar email PK
        varchar token
        timestamp created_at "nullable"
    }

    cache {
        varchar key PK
        text value
        bigint expiration "indexed"
    }

    cache_locks {
        varchar key PK
        varchar owner
        bigint expiration "indexed"
    }

    jobs {
        bigint id PK
        varchar queue "indexed"
        text payload
        smallint attempts
        integer reserved_at "nullable"
        integer available_at
        integer created_at
    }

    job_batches {
        varchar id PK
        varchar name
        integer total_jobs
        integer pending_jobs
        integer failed_jobs
        text failed_job_ids
        text options "nullable"
        integer cancelled_at "nullable"
        integer created_at
        integer finished_at "nullable"
    }

    failed_jobs {
        bigint id PK
        varchar uuid UK
        varchar connection
        varchar queue
        text payload
        text exception
        timestamp failed_at
    }
```

## Request flow: how data reaches these tables

```mermaid
sequenceDiagram
    participant V as StoreArtPiece.vue
    participant R as routes/web.php
    participant F as StoreArtPieceRequest
    participant C as ArtPieceController
    participant DB as Postgres

    V->>R: POST /admin/art-pieces (multipart: name, price, description, images[] files)
    R->>F: validate
    alt invalid
        F-->>V: redirect back with errors (shown under fields)
    else valid
        F->>C: store(validated data)
        C->>C: save each image file to storage/app/public/art-pieces
        C->>DB: transaction: INSERT art_pieces, then INSERT art_piece_images (paths)
        Note over C: if the transaction fails, the saved files are deleted
        C-->>V: redirect back + flash toast
        V->>C: GET /admin (Inertia reload)
        C->>DB: SELECT art_pieces (paginated) + images (eager loaded)
        C-->>V: Dashboard props: artPieces
    end
```

## Current tables (v1)

**`art_pieces`**

- `id` — auto-incrementing primary key
- `name` — built from the show and short description, not typed
  ([ArtPiece::nameFrom()](../../app/Models/ArtPiece.php)); see
  [public-gallery.md](public-gallery.md#behavior)
- `description` — free text, defaults to empty string; at most 150
  characters (`ArtPiece::DESCRIPTION_MAX`), since it's the gallery card's
  text
- `extended_description` — the rest, shown only on the piece's own page,
  after the description; the card ends in "…" when there is one
- `series_id` — the show a piece comes from (`series` table: `name`,
  unique `slug`), or `NULL`. Series are created from the piece forms by
  typing a name ([Series](../../app/Models/Series.php)); deleting one leaves
  its pieces without a series.
- Characters — who appears in a piece (`characters` table: `name`, unique
  `slug`). Many-to-many, so they're linked through `art_piece_character`
  (primary key `(art_piece_id, character_id)`, both `ON DELETE CASCADE`,
  plus an index on `character_id` for the filter). Created from the piece
  forms like series ([Character](../../app/Models/Character.php)).
- View counts — `art_piece_view_counts` (`art_piece_id` primary key and
  `ON DELETE CASCADE`, `views`, `visitors`, `published_at`): each piece's
  views over the Stats period, for the gallery's Most viewed sort. The
  analytics pipeline replaces it whole when it publishes; the store only
  reads it. Pieces nobody viewed have no row.
- `is_scene` — a set of drawings from one scene, listed as one piece:
  a "Scene" tag, "scene" in its URL and a Scenes filter
  ([public-gallery.md](public-gallery.md#behavior)). Default `false`.
- `gallery_position` — the piece's place in the gallery (1 shows first),
  or `NULL` for unranked pieces, which come after the ranked ones. A
  unique constraint, `DEFERRABLE INITIALLY DEFERRED` (checked at commit,
  since moving a piece shifts the others one at a time), keeps two pieces
  from sharing a rank.
- `unranked_position` — the order of the unranked pieces (lowest first),
  set by dragging on the dashboard. New and newly unranked pieces go to
  the front (one below the lowest, so numbers can go below 1); a ranked
  piece keeps its number unused. Filled newest first when added, so the
  order didn't change.
- `price_cents` — money stored as an integer count of cents, never a
  float, to avoid rounding errors. `CHECK (price_cents > 0)` — a piece
  worth $0 isn't a real listing.
- `status` — defaults to `'draft'`. `CHECK (status IN ('draft',
  'published', 'held', 'sold'))` — the database, not just application
  code, makes an invalid status unrepresentable. In PHP it's cast to
  the `App\Enums\ArtPieceStatus` enum (labels, and `isPublic()`: every
  status but `draft` appears in the public gallery). Which status
  can move to which is enforced in PHP by the enum's state machine
  (`allowedTransitions()`, `ArtPiece::transitionTo()`); see
  [public-gallery.md](public-gallery.md#key-decisions).
- `created_at` / `updated_at`

**`art_piece_images`**

- `id`
- `art_piece_id` — foreign key, `ON DELETE CASCADE` (deleting a piece
  deletes its images with it)
- `path` — where the uploaded file lives on the `public` disk (e.g.
  `art-pieces/abc.jpg`). Only the path is stored, not a full URL; the
  `ArtPieceImage::url` accessor builds the URL from the disk config, so
  moving to S3 later is a config change, not a data migration.
  (Renamed from `url` once drag-and-drop upload replaced URL fields.)
- `position` — integer, for ordering multiple images
- `created_at` / `updated_at`

### `site_pages` (text the admins edit)

- `key` — primary key, e.g. `about`
- `heading`, `body` (paragraphs separated by a blank line), `caption`
- The About page's starting text is inserted by its migration.

### `faq_entries` (the chat's answer bank)

- `question`, `answer`, `keywords` (other words people use for the same
  question: "canada overseas abroad")
- `is_published` — drafts are never matched or shown, so an answer goes
  out only once an admin approves it
- `search` — `tsvector`, generated by Postgres from the question and
  keywords (stemmed: "shipping" and "shipped" are both `ship`), so it's
  never out of date
- How the chat uses it: [chat.md](chat.md#the-cascade). A migration
  adds 16 common questions as unpublished drafts with no answers.

### `chat_questions` (what visitors asked the chat)

- `question` (emails become `[email]`, runs of 7+ digits such as phone
  and card numbers become `[number]`:
  [PersonalDataMask](../../app/Services/PersonalDataMask.php)), `answer`,
  `source` (`faq`, `filter`, `ai`, or `store` when it wasn't answered)
- `faq_entry_id`, `art_piece_id` (the piece whose page they asked from),
  both `ON DELETE SET NULL`; `created_at`
- No IP address or visitor id; bots' questions aren't kept; rows older
  than 90 days are deleted daily (`model:prune`, `ChatQuestion::prunable`)
- Admins read them at `/admin/chat-questions` ([chat.md](chat.md#what-the-admins-see))

### `chat_ai_calls` (the chat's AI spending)

- One row per AI call: input, output, cache-write and cache-read tokens,
  `cost_microdollars` (millionths of a dollar, from `config/chat.php`
  prices) and whether it answered; the month's total is the budget check
- No question or answer text; see [chat.md](chat.md#cost-and-the-budget)

### `audit_entries` (the Activity page)

- `user_id` — the admin, `ON DELETE SET NULL`; `user_name` — their name
  at the time, so the entry still reads after the account is deleted
- `action` — what happened ([AuditAction](../../app/Enums/AuditAction.php))
- `subject_type`, `subject_id`, `subject_label` — what it was done to (no
  foreign key, so it survives the piece or order being deleted; the label
  is its name at the time)
- `changes` — `json` (not `jsonb`, which reorders keys), field →
  `[before, after]` as display text, in the order the form shows them
- `ip_address`, `created_at` — no `updated_at`: entries are never edited
  (the model throws if anything tries)

## Indexes on foreign keys

PostgreSQL indexes a foreign key's referenced side (a primary key) but not
the column that points to it, so every foreign-key column has its own
index (migration `add_foreign_key_indexes`): photos by
`(art_piece_id, position)` (how pages load them), an order's items,
payment and shipment by `order_id`, and the rest so deleting a parent
doesn't scan its children. `QueryCountTest` checks list pages for N+1
queries (the same query count for 2 rows as for 12).

## Query statistics

PostgreSQL runs with four settings (`command:` in `compose.yaml` and
`compose.prod.yaml`):

- `pg_stat_statements`: per-query totals (how often each runs, how long
  it takes), in a view of the same name (migration
  `enable_pg_stat_statements`). Counts reset when the database restarts.
- `log_min_duration_statement=500`: any query over 0.5 s goes to the
  database's log.
- `log_lock_waits=on`: so does any wait of over 1 s on another
  transaction's lock.
- `idle_in_transaction_session_timeout=10min`: a connection that opens a
  transaction and then sits idle (a crashed worker, say) is closed, so it
  can't hold locks for hours. Far above any real request or pipeline run.

On the server:

```bash
cd ~/tucker-collection
# The 10 queries that take the most time in total
docker compose -f compose.prod.yaml exec pgsql sh -c 'psql -U "$POSTGRES_USER" -d "$POSTGRES_DB" -c "
  select calls, round(mean_exec_time::numeric, 1) as avg_ms,
         round(total_exec_time::numeric) as total_ms, left(query, 80) as query
  from pg_stat_statements order by total_exec_time desc limit 10"'
# Slow queries and lock waits
docker compose -f compose.prod.yaml logs pgsql | grep -E "duration:|still waiting"
```

## Why this schema, and what it's scoped to

This is deliberately scoped to exactly what the current admin "Add Art
Piece" dialog collects: name, description, price, and uploaded image
files. No column exists here that isn't backed by a real, currently-used
field — adding unused columns now would be building for a hypothetical
future requirement rather than the app's actual current state.

## Deferred from the original (Fable-built) schema

An earlier version of this project's schema (`art_pieces` +
`art_piece_images`) included several fields this v1 intentionally
leaves out, since the current form doesn't collect them yet:

- `slug` — a unique, URL-safe identifier for the piece's public page.
  Would be auto-derived from `name` when that public page is built.
- `series`, `year`, `medium`, `width_mm`, `height_mm` — descriptive
  metadata for the physical piece.
- `provenance` (jsonb) — acquisition history, schemaless per piece.
- On images: `is_primary` (which image is the main display photo).
  Resized copies exist but aren't columns: their paths follow from the
  photo's path (see image-upload.md, "Smaller copies"). Uploads are now real files
  stored by `path` on the local `public` disk; moving them to S3 is a
  later step.

These aren't oversights — they're the next real expansions, added when
the feature that actually needs them gets built, not before.
