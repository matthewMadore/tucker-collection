"""Tests for tucker_analytics.transform.fact_builder."""

import uuid
from datetime import UTC, date, datetime, timedelta
from typing import Any

from tests.helpers import NOON, insert_event, insert_piece, insert_series, stage
from tucker_analytics.transform import (
    BotFilter,
    DateDimensionBuilder,
    FactBuilder,
    PieceHistoryBuilder,
    Sessionizer,
)
from tucker_analytics.types import Connection


def prepare(conn: Connection, timezone: str = "UTC", now: datetime = NOON) -> None:
    """Stage, clean and build the dimensions, as a run would."""
    stage(conn)
    BotFilter(conn).apply()
    Sessionizer(conn, gap_minutes=30).apply()
    DateDimensionBuilder(conn, timezone).build(today=date(2026, 12, 20), period_days=1)
    PieceHistoryBuilder(conn).build(now)


def facts(conn: Connection) -> list[dict[str, Any]]:
    return list(conn.execute("select * from analytics.fact_event order by event_id"))


def test_kept_events_become_facts_with_their_keys(conn: Connection) -> None:
    series = insert_series(conn, "The Simpsons")
    piece = insert_piece(conn, series_id=series)
    visitor = uuid.uuid4()
    view = insert_event(conn, visitor_id=visitor, path=f"/art/{piece}", art_piece_id=piece)
    insert_event(conn, is_bot=True)
    prepare(conn)

    assert FactBuilder(conn, "UTC").build() == 1

    (fact,) = facts(conn)
    piece_key = conn.execute(
        "select piece_key from analytics.dim_piece where piece_id = %s", (piece,)
    ).fetchone()
    assert piece_key is not None
    assert fact["event_id"] == view
    assert fact["date_key"] == 20261220
    assert (fact["piece_key"], fact["art_piece_id"]) == (piece_key["piece_key"], piece)
    assert fact["series_id"] == series
    assert (fact["session_number"], fact["session_id"]) == (1, f"{visitor}-1")
    assert fact["run_id"] == 1


def test_a_fact_points_at_the_piece_as_it_was_when_it_happened(conn: Connection) -> None:
    piece = insert_piece(conn, price_cents=25000)
    PieceHistoryBuilder(conn).build(NOON - timedelta(days=1))
    conn.execute("update public.art_pieces set price_cents = 20000 where id = %s", (piece,))
    before = insert_event(conn, art_piece_id=piece, occurred_at=NOON - timedelta(minutes=10))
    after = insert_event(conn, art_piece_id=piece, occurred_at=NOON + timedelta(minutes=10))
    prepare(conn, now=NOON)

    FactBuilder(conn, "UTC").build()

    prices = {
        row["event_id"]: row["price_cents"]
        for row in conn.execute(
            """select f.event_id, p.price_cents from analytics.fact_event f
               join analytics.dim_piece p using (piece_key)"""
        )
    }
    assert prices == {before: 25000, after: 20000}


def test_an_unknown_piece_keeps_its_id_without_a_key(conn: Connection) -> None:
    insert_event(conn, art_piece_id=999)
    prepare(conn)

    FactBuilder(conn, "UTC").build()

    (fact,) = facts(conn)
    assert (fact["piece_key"], fact["art_piece_id"]) == (None, 999)


def test_the_day_is_the_stores_day(conn: Connection) -> None:
    insert_event(conn, occurred_at=datetime(2026, 12, 20, 2, tzinfo=UTC))
    prepare(conn, timezone="America/Los_Angeles")

    FactBuilder(conn, "America/Los_Angeles").build()

    assert facts(conn)[0]["date_key"] == 20261219


def test_loading_the_same_events_again_adds_nothing(conn: Connection) -> None:
    insert_event(conn)
    prepare(conn)
    builder = FactBuilder(conn, "UTC")
    builder.build()

    assert builder.build() == 0
    assert len(facts(conn)) == 1
