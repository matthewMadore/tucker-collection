# Data model

Status: **built (2026-12-26) and running hourly in production**. Everything below lives in the `analytics` Postgres
schema (created by the pipeline's migrations) unless it says `public`.

Layers, from raw to ready:

```
public.events ─► stg_events ─► fact_event ◄── dim_date
public.art_pieces ─► dim_piece (SCD2) ──┘  ◄── dim_series
public.orders/order_items ────────────────┘
                     fact_event ─► mart_* (published) ─► /stats
```

## Run log

### `pipeline_runs`

One row per requested run. Laravel inserts requests; the worker updates
them. The newest `succeeded` row's `finished_at` is the Stats page's
**Last updated**.

| Column                                      | Notes                                             |
| ------------------------------------------- | ------------------------------------------------- |
| `id`                                        | bigint, primary key                               |
| `trigger`                                   | `schedule` or `admin`                             |
| `requested_by_user_id`                      | the admin, for `admin` runs                       |
| `status`                                    | `requested` → `running` → `succeeded` or `failed` |
| `requested_at`, `started_at`, `finished_at` | timestamps                                        |
| `watermark_from`, `watermark_to`            | the event ids this run covered                    |
| `events_read`, `events_loaded`              | counts, for monitoring                            |
| `failed_check`, `error`                     | why it failed, if it did (no personal data)       |

A partial unique index allows at most one run that's `requested` or
`running`, so a double click or an hourly run during a manual one can't
queue twice.

## Staging

### `stg_events`

A typed copy of the events read by a run (`id > watermark`). Rebuilt
each run; it's the input to the transforms. Same columns as
`public.events`, plus `run_id`.

## Star schema

### `fact_event`

Grain: **one cleaned event**. Built from `stg_events` after:

1. **Bot filter:** drop rows with `is_bot`.
2. **Deduplicator:** drop the same event from the same visitor (same
   type, piece, photo and filter) within 2 seconds of the previous one.
3. **Sessionizer:** group a visitor's events into sessions, starting a
   new one after 30 minutes without activity (SQL window functions:
   `lag()` over the visitor's events, then a running sum).

Indexed by time, by visitor and time, and by `piece_key` and `date_key`
(migration 007), the keys the marts join on.

| Column                                                                  | Notes                                                          |
| ----------------------------------------------------------------------- | -------------------------------------------------------------- |
| `event_id`                                                              | from `public.events.id`; unique, so reloading is safe          |
| `event_type`                                                            |                                                                |
| `occurred_at`, `date_key`                                               | `date_key` → `dim_date`                                        |
| `visitor_id`, `session_id`                                              | `session_id` = visitor + session number                        |
| `piece_key`                                                             | → `dim_piece`: the version of the piece valid at `occurred_at` |
| `series_key`                                                            | → `dim_series`                                                 |
| `image_id`, `image_position`, `filter`, `referrer_host`, `device_class` |                                                                |
| `run_id`                                                                | the run that loaded it                                         |

### `dim_piece` (SCD Type 2)

One row per **version** of a piece. Each run snapshots the tracked
columns of `public.art_pieces`; when they differ from the current
version, that version is closed (`valid_to` set) and a new one opened.

| Column                                                                       | Notes           |
| ---------------------------------------------------------------------------- | --------------- |
| `piece_key`                                                                  | surrogate key   |
| `piece_id`                                                                   | the store's id  |
| `name`, `series_id`, `price_cents`, `status`, `gallery_position`, `is_scene` | tracked columns |
| `valid_from`, `valid_to`, `is_current`                                       |                 |

Tracking the gallery rank means every rank change is a new version,
so a fact keeps the rank its piece had when it happened: "did moving
a piece to #1 get it more views?" is a join, not a guess.

Limitation: changes are seen at run time, so two changes within an hour
become one version. That's fine for hourly reporting.

### `dim_series`, `dim_character`, `dim_date`

`dim_series` and `dim_character`: one row per series and per character
(type 1: the current name, kept after deletion), built by one shared
`NamedDimensionBuilder`. `dim_character` labels the Filter menu's
character choices (`character:<slug>`) in `mart_filters`. `dim_date`:
one row per day, generated (date, week, month, year, weekday).

## Marts (what the Stats page reads)

Built from the star schema in a build area, checked, then swapped in
with the live marts in one transaction (write-audit-publish). Every
number is defined in [metrics.md](metrics.md).

| Mart                  | Grain                          | Feeds                                     |
| --------------------- | ------------------------------ | ----------------------------------------- |
| `mart_site_daily`     | day                            | visits over time, totals                  |
| `mart_piece_stats`    | piece (last 30 days, all time) | most viewed, most asked about, the funnel |
| `mart_series_stats`   | series                         | series popularity                         |
| `mart_photo_position` | piece × photo position         | which photo people open (≥ 30 views only) |
| `mart_filters`        | filter value                   | what visitors filter for                  |
| `mart_referrers`      | referrer host                  | where visitors come from                  |
| `mart_devices`        | device class                   | phone vs desktop                          |

## Serving back to the store

Publishing (after the checks pass, in the same transaction) writes two
store tables the pipeline owns the contents of, and Laravel the shape:

- `stats_snapshots`: one JSON payload per run, for the Stats page.
- `art_piece_view_counts`: each piece's views and visitors over the
  period, from `mart_piece_stats`, replaced whole each time (pieces with
  no views, or deleted from the store, get no row). The gallery's **Most
  viewed** sort reads it, so the store sorts by cleaned numbers (bots and
  double-fires removed) without querying raw events: the warehouse
  feeding the app back ("reverse ETL").

## Data-quality checks (the "audit" step)

Run against the new build before publishing. Any **error** fails the
run and leaves the live marts as they were; **warnings** are logged.

| Check               | Severity | Rule                                                                   |
| ------------------- | -------- | ---------------------------------------------------------------------- |
| Row count           | error    | every event read is either loaded or counted as a bot or duplicate     |
| Nulls               | error    | required columns of `fact_event` and the marts are never null          |
| Keys                | error    | every `piece_key`, `series_key` and `date_key` exists in its dimension |
| One current version | error    | each piece has exactly one `is_current` row in `dim_piece`             |
| Freshness           | warning  | the newest event is less than 2 days old (quiet days happen)           |
| Mart totals         | error    | `mart_site_daily` page views add up to the `page_view` facts           |
