# Tucker Analytics

The data pipeline behind The Tucker Collection's public **Stats** page
and the gallery's **Most viewed** sort. The store (Laravel, the rest of
this repository) records anonymous views and clicks; this Python
project turns them into a star schema and reporting tables (marts),
checks them, and publishes a snapshot the Stats page shows, plus each
piece's view counts. It runs every hour, or when an admin presses
**Update analytics now**.

- [docs/plan.md](docs/plan.md): the design and why
- [docs/events.md](docs/events.md): what the store records
- [docs/data-model.md](docs/data-model.md): the tables, checks and what
  is published back to the store
- [docs/metrics.md](docs/metrics.md): how every number is defined

## How it runs

One small container, `analytics`, runs `tucker-analytics worker`, next
to the store in both Sail (`compose.yaml`) and production
(`compose.prod.yaml`). At startup it applies its own migrations (the
`analytics` schema; Laravel's migrations own `public`), then waits for
a run request: the store NOTIFYs on `analytics_run` (hourly from the
scheduler, or the admin's button), with a 60-second poll as a backup.

Each run is one transaction: extract new events, clean them (bots,
double-fires, visits), build the dimensions and facts, build the marts,
run the quality checks, and only then publish. A failed check rolls it
all back, and the Stats page keeps its last good numbers.

## Commands

Locally, with Sail running (`./vendor/bin/sail up -d`):

```bash
./vendor/bin/sail exec analytics tucker-analytics sample    # add ~300 fake visitors (never in production)
./vendor/bin/sail exec analytics tucker-analytics run       # run the pipeline now, here
./vendor/bin/sail exec analytics tucker-analytics request   # ask the worker for a run
./vendor/bin/sail exec analytics tucker-analytics status    # the last 10 runs
./vendor/bin/sail logs analytics                            # what the worker did
```

`sample` takes `--visitors`, `--days` and `--seed`. To clear sample
visits and start over:

```bash
./vendor/bin/sail psql -c "truncate events, stats_snapshots, art_piece_view_counts, pipeline_runs cascade; drop schema analytics cascade"
./vendor/bin/sail restart analytics
```

On the server, the same commands run through
`docker compose -f compose.prod.yaml exec analytics tucker-analytics ...`.

## Run the checks and tests

You need Docker.

```bash
cd analytics
docker compose run --rm --build tests     # ruff, format, mypy, pytest with coverage
docker compose down -v                    # stop and delete the test database
```

The tests use their own database with a copy of the store's tables
([tests/fixtures/store_schema.sql](tests/fixtures/store_schema.sql));
change it with the Laravel migrations it mirrors.
