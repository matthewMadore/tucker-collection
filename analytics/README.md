# Tucker Analytics

The data pipeline behind The Tucker Collection's public **Stats** page.
The store (Laravel, the rest of this repository) records anonymous views
and clicks; this Python project turns them into a star schema and
reporting tables, checks them, and publishes a snapshot the Stats page
shows. It runs every hour, or when an admin presses **Update analytics
now**.

Being built in small steps; see [docs/plan.md](docs/plan.md).

## Run the checks and tests

You need Docker.

```
cd analytics
docker compose run --rm --build tests     # ruff, format, mypy, pytest with coverage
docker compose down -v                    # stop and delete the test database
```
