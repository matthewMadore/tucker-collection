"""Rows for the store's tables, for tests."""

import json
import uuid
from dataclasses import dataclass
from datetime import UTC, date, datetime
from pathlib import Path

from tucker_analytics.database import fetch_all, fetch_one
from tucker_analytics.extract import EventExtractor
from tucker_analytics.marts import ALL_MARTS, BUILD_PREFIX, Mart, MartBuilder
from tucker_analytics.models import CheckContext, MartWindow, PipelineRun
from tucker_analytics.rows import PipelineRunRow
from tucker_analytics.stats_payload import StatsPayload
from tucker_analytics.transform import (
    BotFilter,
    CharacterDimensionBuilder,
    DateDimensionBuilder,
    Deduplicator,
    FactBuilder,
    PieceHistoryBuilder,
    SeriesDimensionBuilder,
    Sessionizer,
)
from tucker_analytics.types import Connection, Params, Row

NOON = datetime(2026, 12, 20, 12, 0, tzinfo=UTC)
"""A fixed moment, so tests don't depend on the clock."""


def one_row(row: Row | None) -> Row:
    """Return the row a query was expected to find."""
    assert row is not None, "expected one row"
    return row


def int_value(value: object) -> int:
    """Return a value a test expects to be a whole number."""
    assert isinstance(value, int), f"{value!r} is not an int"
    return value


def inserted_id(row: Row | None) -> int:
    """Return the id an ``insert ... returning id`` gave back."""
    return int_value(one_row(row)["id"])


def column[T](conn: Connection, kind: type[T], query: str, params: Params = ()) -> list[T]:
    """Return a one-column query's values, each checked as ``kind``."""
    values: list[T] = []
    for row in conn.execute(query, params):
        (value,) = row.values()
        assert isinstance(value, kind), f"{value!r} is not a {kind.__name__}"
        values.append(value)
    return values


def value[T](conn: Connection, kind: type[T], query: str, params: Params = ()) -> T:
    """Return a query's one value, checking it is a ``kind``."""
    (only,) = column(conn, kind, query, params)
    return only


CONTRACT = Path(__file__).parent / "fixtures" / "stats_snapshot.json"
"""The example Stats payload the pipeline and the store both test."""


def example_payload() -> StatsPayload:
    """Return the example Stats payload."""
    payload: StatsPayload = json.loads(CONTRACT.read_text())
    return payload


@dataclass(frozen=True)
class StoredSnapshot:
    """A row of the store's stats_snapshots table."""

    id: int
    pipeline_run_id: int
    payload: StatsPayload
    published_at: datetime


def snapshots(conn: Connection) -> list[StoredSnapshot]:
    """Return the stored snapshots, oldest first."""
    return fetch_all(
        conn,
        StoredSnapshot,
        """select id, pipeline_run_id, payload, published_at from public.stats_snapshots
           order by published_at, id""",
    )


@dataclass(frozen=True)
class NameAndSlug:
    """A dimension row's name and slug."""

    name: str
    slug: str


def insert_event(conn: Connection, **columns: object) -> int:
    """Insert one event (by default, a desktop page view at noon)."""
    values: dict[str, object] = {
        "event_uuid": uuid.uuid4(),
        "event_type": "page_view",
        "occurred_at": NOON,
        "visitor_id": uuid.uuid4(),
        "path": "/",
        "device_class": "desktop",
        "is_bot": False,
        **columns,
    }
    names = ", ".join(values)
    placeholders = ", ".join(f"%({name})s" for name in values)
    row = conn.execute(
        f"insert into public.events ({names}) values ({placeholders}) returning id", values
    ).fetchone()
    return inserted_id(row)


def insert_run(conn: Connection, **columns: object) -> int:
    """Insert a pipeline run (a requested, scheduled one by default)."""
    values: dict[str, object] = {
        "trigger": "schedule",
        "status": "requested",
        "requested_at": NOON,
        **columns,
    }
    names = ", ".join(values)
    placeholders = ", ".join(f"%({name})s" for name in values)
    row = conn.execute(
        f"insert into public.pipeline_runs ({names}) values ({placeholders}) returning id",
        values,
    ).fetchone()
    return inserted_id(row)


def run_row(conn: Connection, run_id: int) -> Row:
    """Return a pipeline_runs row (its values compared as they are)."""
    return one_row(
        conn.execute("select * from public.pipeline_runs where id = %s", (run_id,)).fetchone()
    )


def stage(conn: Connection) -> None:
    """Copy every event into staging, as a run's extract would."""
    EventExtractor(conn).extract(run_id=1, after=0)


def staged(conn: Connection) -> dict[int, Row]:
    """Return the staged events by event id."""
    rows = conn.execute("select * from analytics.stg_events order by event_id").fetchall()
    return {int_value(row["event_id"]): row for row in rows}


def insert_series(conn: Connection, name: str, slug: str | None = None) -> int:
    """Insert a series and return its id."""
    row = conn.execute(
        "insert into public.series (name, slug) values (%s, %s) returning id",
        (name, slug or name.lower().replace(" ", "-")),
    ).fetchone()
    return inserted_id(row)


def insert_character(conn: Connection, name: str, slug: str | None = None) -> int:
    """Insert a character and return its id."""
    row = conn.execute(
        "insert into public.characters (name, slug) values (%s, %s) returning id",
        (name, slug or name.lower().replace(" ", "-")),
    ).fetchone()
    return inserted_id(row)


def insert_piece(conn: Connection, name: str = "Owl storyboard", **columns: object) -> int:
    """Insert a piece (published, $100 by default) and return its id."""
    values: dict[str, object] = {
        "name": name,
        "price_cents": 10000,
        "status": "published",
        **columns,
    }
    names = ", ".join(values)
    placeholders = ", ".join(f"%({name})s" for name in values)
    row = conn.execute(
        f"insert into public.art_pieces ({names}) values ({placeholders}) returning id", values
    ).fetchone()
    return inserted_id(row)


def insert_image(conn: Connection, art_piece_id: int, position: int = 0) -> int:
    """Insert one of a piece's photos and return its id."""
    row = conn.execute(
        """insert into public.art_piece_images (art_piece_id, path, position)
           values (%s, %s, %s) returning id""",
        (art_piece_id, f"art-pieces/{art_piece_id}-{position}.jpg", position),
    ).fetchone()
    return inserted_id(row)


WINDOW = MartWindow(
    start=date(2026, 12, 14),
    end=date(2026, 12, 20),
    timezone="UTC",
    min_rate_visitors=2,
    min_cover_opens=3,
    min_cover_share=0.4,
)
"""A week ending on NOON's day, with small thresholds for tests."""


def load_facts(conn: Connection, window: MartWindow = WINDOW) -> None:
    """Run every step up to the facts, as a run would."""
    stage(conn)
    BotFilter(conn).apply()
    Deduplicator(conn, window_seconds=2).apply()
    Sessionizer(conn, gap_minutes=30).apply()
    SeriesDimensionBuilder(conn).build()
    CharacterDimensionBuilder(conn).build()
    period_days = (window.end - window.start).days + 1
    DateDimensionBuilder(conn, window.timezone).build(today=window.end, period_days=period_days)
    PieceHistoryBuilder(conn).build(NOON)
    FactBuilder(conn, window.timezone).build()


def build_mart(conn: Connection, mart: Mart, window: MartWindow = WINDOW) -> list[Row]:
    """Load the facts, build one mart and return its rows in order."""
    load_facts(conn, window)
    MartBuilder(conn).build([mart], window)
    rows = conn.execute(f"select * from analytics.{BUILD_PREFIX}{mart.name} order by 1, 2")
    return list(rows)


CONTEXT = CheckContext(run_id=1, window=WINDOW, now=NOON, freshness_days=2)
"""Checks' view of the run load_facts loads."""


def build_all(conn: Connection) -> None:
    """Load the facts and build every mart, ready for the checks."""
    load_facts(conn)
    MartBuilder(conn).build(ALL_MARTS, WINDOW)


def go_live(conn: Connection) -> None:
    """Build every mart and rename the build tables to live names."""
    build_all(conn)
    for mart in ALL_MARTS:
        conn.execute(f"drop table if exists analytics.{mart.name}")
        conn.execute(f"alter table analytics.{BUILD_PREFIX}{mart.name} rename to {mart.name}")


def running_run(conn: Connection, **columns: object) -> PipelineRun:
    """Insert a running run, as if the worker had claimed it."""
    run_id = insert_run(conn, status="running", started_at=NOON, **columns)
    return PipelineRun.from_row(
        fetch_one(
            conn,
            PipelineRunRow,
            """select id, trigger, status, requested_at, started_at
               from public.pipeline_runs where id = %s""",
            (run_id,),
        )
    )
