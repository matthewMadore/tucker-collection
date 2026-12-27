"""Rows for the store's tables, for tests."""

import uuid
from datetime import UTC, date, datetime
from typing import Any

from tucker_analytics.database import require_row
from tucker_analytics.extract import EventExtractor
from tucker_analytics.marts import ALL_MARTS, BUILD_PREFIX, Mart, MartBuilder
from tucker_analytics.models import CheckContext, MartWindow, PipelineRun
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
from tucker_analytics.types import Connection

NOON = datetime(2026, 12, 20, 12, 0, tzinfo=UTC)
"""A fixed moment, so tests don't depend on the clock."""


def insert_event(conn: Connection, **columns: Any) -> int:
    """Insert one event (by default, a desktop page view at noon)."""
    values: dict[str, Any] = {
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
    event_id: int = require_row(row)["id"]
    return event_id


def insert_run(conn: Connection, **columns: Any) -> int:
    """Insert a pipeline run (a requested, scheduled one by default)."""
    values: dict[str, Any] = {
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
    run_id: int = require_row(row)["id"]
    return run_id


def run_row(conn: Connection, run_id: int) -> dict[str, Any]:
    """Return a pipeline_runs row."""
    return require_row(
        conn.execute("select * from public.pipeline_runs where id = %s", (run_id,)).fetchone()
    )


def stage(conn: Connection) -> None:
    """Copy every event into staging, as a run's extract would."""
    EventExtractor(conn).extract(run_id=1, after=0)


def staged(conn: Connection) -> dict[int, dict[str, Any]]:
    """Return the staged events by event id."""
    rows = conn.execute("select * from analytics.stg_events order by event_id").fetchall()
    return {row["event_id"]: row for row in rows}


def insert_series(conn: Connection, name: str, slug: str | None = None) -> int:
    """Insert a series and return its id."""
    row = conn.execute(
        "insert into public.series (name, slug) values (%s, %s) returning id",
        (name, slug or name.lower().replace(" ", "-")),
    ).fetchone()
    series_id: int = require_row(row)["id"]
    return series_id


def insert_character(conn: Connection, name: str, slug: str | None = None) -> int:
    """Insert a character and return its id."""
    row = conn.execute(
        "insert into public.characters (name, slug) values (%s, %s) returning id",
        (name, slug or name.lower().replace(" ", "-")),
    ).fetchone()
    character_id: int = require_row(row)["id"]
    return character_id


def insert_piece(conn: Connection, name: str = "Owl storyboard", **columns: Any) -> int:
    """Insert a piece (published, $100 by default) and return its id."""
    values: dict[str, Any] = {"name": name, "price_cents": 10000, "status": "published", **columns}
    names = ", ".join(values)
    placeholders = ", ".join(f"%({name})s" for name in values)
    row = conn.execute(
        f"insert into public.art_pieces ({names}) values ({placeholders}) returning id", values
    ).fetchone()
    piece_id: int = require_row(row)["id"]
    return piece_id


def insert_image(conn: Connection, art_piece_id: int, position: int = 0) -> int:
    """Insert one of a piece's photos and return its id."""
    row = conn.execute(
        """insert into public.art_piece_images (art_piece_id, path, position)
           values (%s, %s, %s) returning id""",
        (art_piece_id, f"art-pieces/{art_piece_id}-{position}.jpg", position),
    ).fetchone()
    image_id: int = require_row(row)["id"]
    return image_id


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


def build_mart(conn: Connection, mart: Mart, window: MartWindow = WINDOW) -> list[dict[str, Any]]:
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


def running_run(conn: Connection, **columns: Any) -> PipelineRun:
    """Insert a running run, as if the worker had claimed it."""
    run_id = insert_run(conn, status="running", started_at=NOON, **columns)
    return PipelineRun.from_row(run_row(conn, run_id))
