# Tucker Analytics: plan

Status: **built (2026-12-26) and running hourly in production**. Written 2026-12-26 as the plan; the
built pipeline follows it (see [README](../README.md)).

Tucker Analytics turns visitors' views and clicks on The Tucker Collection
into a public **Stats** page: what people look at, what they ask about,
and where they come from. The store (Laravel) records events, a Python
pipeline turns them into a small star schema and reporting tables
("marts"), and the Stats page reads the marts.

It runs **every hour**, and an admin can run it right away with an
**Update analytics now** button. The page shows when the numbers were
last updated.

Related documents:

- [events.md](events.md): what the store records, and what it never
  records
- [data-model.md](data-model.md): every table, from raw events to marts
- [metrics.md](metrics.md): the metric dictionary (what each number on
  the Stats page means, exactly)

## Goals

1. **Useful to Gina:** which pieces and series get attention, which get
   asked about, where visitors come from, and which photo of a piece
   people open most.
2. **Built to data engineering standards:** incremental, safe to rerun,
   tested, checked for data quality before publishing, and documented.
3. **Right-sized:** runs on the existing t3.small (2 GB) next to the
   store, for $0 extra. No Airflow (it needs about 4 GB).

Not goals: real-time numbers, tracking individuals, advertising, or
sharing data with third parties.

## Architecture

```
 Laravel store (source)          Python pipeline: tucker_analytics          Laravel (serving)
 ──────────────────────          ─────────────────────────────────          ─────────────────
 browser beacons ─┐
 server events ───┴─► public.events (append-only, anonymous)
                                  │
              EXTRACT  new events since the last run (watermark: event id)
                                  ▼
                       analytics.stg_events        typed copy of new events
                                  │
              TRANSFORM (SQL in Postgres: ELT)
                drop bots · drop double-fires · sessionize (30 min)
                                  ▼
                       star schema:  fact_event
                                     dim_piece (SCD Type 2) · dim_series · dim_date
                                  │
              AUDIT    data-quality checks on the new build
                                  │  all pass?
              PUBLISH  swap the new marts in, in one transaction
                                  ▼
                       analytics.mart_*                     ─────────►  /stats page
                                                                         "Last updated …"
 triggers:
   Laravel scheduler, hourly ──┐
   admin "Update analytics     ├─► analytics.pipeline_runs (status: requested)
   now" button ────────────────┘        + NOTIFY analytics_run
                                         │
                       Python worker (LISTEN, or poll every 60 s)
                       claims the request, runs the pipeline, records the result
```

### Key decisions

| Decision                                                              | Why                                                                                                                                                                                                                                  |
| --------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| **Python in this repo** (`analytics/`), with its own `pyproject.toml` | The events table is a contract between Laravel and Python; changing both in one commit keeps them in step. One CD pipeline deploys both.                                                                                             |
| **Both triggers just request a run** (a row in `pipeline_runs`)       | One code path for scheduled and manual runs. Laravel never runs Python directly; the worker is the only thing that runs the pipeline. Simple to test, and the run log is the "last updated" source.                                  |
| **Worker claims runs with `FOR UPDATE SKIP LOCKED`**                  | A standard Postgres job-queue pattern: two workers (or a double click) can never run the same request twice.                                                                                                                         |
| **ELT: transforms are SQL inside Postgres**                           | The data never leaves the database, so the worker stays small (about 50 MB idle, 100 to 200 MB while running). It's also how warehouses work.                                                                                        |
| **Incremental extract with a watermark**                              | Each run reads only events newer than the last loaded one. Rerunning a finished run changes nothing.                                                                                                                                 |
| **Write-audit-publish**                                               | New marts are built beside the live ones, checked, and swapped in only if every check passes. A bad run leaves the Stats page showing the last good numbers.                                                                         |
| **`dim_piece` keeps history (SCD Type 2)**                            | Prices and statuses change. Each version of a piece is kept with when it was valid, so "views while it cost $250" stays right after a price change.                                                                                  |
| **Hourly, no Airflow**                                                | Airflow needs about 4 GB; the server has 2 GB. A worker plus Laravel's existing scheduler does the same job at this size. Hourly costs nothing extra: a run takes seconds of CPU on a server that's paid for by the hour either way. |
| **Anonymous by design**                                               | No IP addresses, no user agents, no personal data in events; a random visitor ID that can't be linked to a person. See [events.md](events.md#privacy).                                                                               |
| **Admins' own browsing isn't recorded**                               | Gina looking at her own pieces would inflate the numbers.                                                                                                                                                                            |

## What gets built

### Laravel (PHP)

- `events` table (migration) and an `Event` model.
- `POST /events`: the collector for browser events. Validates against
  the event contract, rate-limited, CSRF-exempt (browsers send it with
  `navigator.sendBeacon`, which can't add the token; it only accepts
  anonymous analytics). Ignores logged-in admins.
- Server-side events where the server is the source of truth:
  `contact_sent` (in `ContactController::store`). Purchases are read from
  the `orders` table directly, not tracked as events.
- `useTrack()` composable in Vue: sends `page_view`, `photo_view`,
  `filter_used` and `ask_clicked`.
- Hourly schedule in `routes/console.php`: requests a run (skipped if one
  is already requested or running).
- **Stats** tab in the public header, next to About and Contact:
  `/stats`, public. Shows the marts and **Last updated**.
- **Update analytics now** button on `/stats`, for logged-in admins only.
  Before running it asks:

    > Recalculate the analytics now? It takes about a minute. Visitors keep
    > seeing the current numbers until it finishes. It also runs by itself
    > every hour.

    Disabled while a run is requested or running; rate-limited.

- Pest tests for all of the above.

### Python (`analytics/`)

One class per file, except small records and enums, which share a
module (`models.py`, `enums.py`), and the series and character
dimension builders, which share `named_dimension_builder.py` with their
base class. Tests mirror `src/` (for example
`src/tucker_analytics/transform/bot_filter.py` ↔
`tests/integration/transform/test_bot_filter.py`).

```
analytics/
  pyproject.toml  uv.lock  Dockerfile  README.md
  docs/            plan.md  events.md  data-model.md  metrics.md
  src/tucker_analytics/
    cli.py                         migrate · run · worker · sample · backfill
    settings.py  database.py  logging_config.py  types.py  py.typed
    enums.py                       RunStatus · RunTrigger · CheckSeverity
    models.py                      PipelineRun · CheckResult · RunSummary · MartWindow …
    extract/       event_extractor.py
    transform/     bot_filter.py  deduplicator.py  sessionizer.py
                   piece_history_builder.py  fact_builder.py  mart_builder.py
    quality/       check.py (base)  row_count_check.py  null_check.py
                   key_check.py  freshness_check.py  quality_gate.py
    publish/       publisher.py
    repositories/  run_repository.py  event_repository.py  mart_repository.py
    pipeline/      pipeline.py  worker.py  run_claimer.py
    sample/        sample_events.py   (realistic fake events for demos and tests)
    migrations/    001_analytics_schema.sql  002_pipeline_runs.sql  …
  tests/
    unit/…           pure Python: settings, enums, models, quality gate,
                     worker loop (with fakes)
    integration/…    SQL steps against a real Postgres in Docker
    conftest.py  helpers.py
```

Standards, the same as pharmacy-feeds:

- Python 3.14+ (moved from 3.12 on 2026-12-27: 3.12 gets security fixes only now; 3.14 is the mature, fully supported release, not the newest), **uv**, hatchling, `src/` layout, `py.typed`.
- **ruff** with `E W F I N B UP ANN D G LOG`, Google docstrings, 99
  character lines, 72 character docstrings; `ruff format`.
- **mypy strict** on `src` and `tests`.
- **pytest** strict (`--strict-markers --strict-config`,
  `filterwarnings = error`, `xfail_strict`), **branch coverage ≥ 95%**.
- psycopg 3 with dict rows; repositories own the SQL; models are frozen
  dataclasses; enums for every fixed set of values.
- JSON logs to stderr, with no personal data.
- Numbered SQL migrations, recorded in a migrations table.
- pre-commit, and a CI job (ruff, format, mypy, pytest with a Postgres
  service) beside the existing PHP job.

### Deploy

- `analytics` service in `compose.prod.yaml`: built from
  `analytics/Dockerfile` (python:3.14-slim + uv), runs
  `tucker-analytics worker`, `mem_limit: 256m`, `restart: unless-stopped`.
- `scripts/deploy.sh` also runs `tucker-analytics migrate`.
- A 2 GB swap file on the server, as a safety net (one-time, by hand).
- Database roles: the pipeline connects as `tucker_analytics` (reads
  `public.events` and the store tables it needs, writes `analytics.*`);
  Laravel reads `analytics.mart_*` and `pipeline_runs`, and inserts run
  requests.

## Phases

Each phase ends with passing tests, a push, and an automatic deploy.

### Phase 1: collect (store side) and the Python skeleton

- [ ] `events` table, collector endpoint, `useTrack()`, admin exclusion,
      `contact_sent`; Pest tests.
- [x] `analytics/` project with all tooling, CI job, Dockerfile.
- [x] `migrate`, `analytics` schema, `pipeline_runs`, `stg_events`.
- [x] Extract with the watermark; `run` command; run log.
- [x] `sample` command (fake events for demos and tests).

### Phase 2: model and check

- [x] Transforms: bot filter, deduplicator, sessionizer.
- [x] `dim_date`, `dim_series`, `dim_piece` (SCD Type 2), `fact_event`.
- [x] Quality checks and the quality gate.
- [x] Integration tests for every SQL step; coverage ≥ 95%.

### Phase 3: serve

- [x] Marts and the write-audit-publish swap.
- [x] Worker (LISTEN/NOTIFY with polling backup, `SKIP LOCKED` claim).
- [x] Hourly schedule; **Update analytics now** button with its warning.
- [x] **Stats** tab and page with **Last updated**.
- [x] `analytics` container in production (deploys on the next push).
- [ ] Swap file on the server.
- [ ] `analytics/README.md` with a diagram and how to run it.

### Later (not now)

- Retention: delete raw events older than about 13 months once they're
  in the marts.
- `backfill` for rebuilding the marts from all events after a logic
  change.
- Chatbot questions as another event source.
- Build the analytics image in CI and push it to ECR.

## Decisions made

1. **Real numbers, however small:** the Stats page shows actual counts.
   The only threshold is statistical: a rate (like the ask rate) or the
   cover-candidate hint appears once at least 30 visitors or photo
   opens are behind it, because a rate from a handful of visitors is
   noise. The counts themselves always show.
2. **Everything on the Stats page is public**, including per-piece views
   and asks. Only the **Update analytics now** button is admin-only.
