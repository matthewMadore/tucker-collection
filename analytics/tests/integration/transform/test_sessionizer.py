"""Tests for tucker_analytics.transform.sessionizer."""

import uuid
from datetime import timedelta

from tests.helpers import NOON, insert_event, stage, staged
from tucker_analytics.database import require_row
from tucker_analytics.transform import BotFilter, Sessionizer
from tucker_analytics.types import Connection

VISITOR = uuid.uuid4()


def at(minutes: float, visitor: uuid.UUID = VISITOR, **columns: object) -> dict[str, object]:
    return {"visitor_id": visitor, "occurred_at": NOON + timedelta(minutes=minutes), **columns}


def sessions(conn: Connection) -> list[int | None]:
    return [row["session_number"] for row in staged(conn).values()]


def test_a_pause_longer_than_the_gap_starts_a_new_visit(conn: Connection) -> None:
    for minute in (0, 10, 25, 70, 75):
        insert_event(conn, **at(minute))
    stage(conn)

    assert Sessionizer(conn, gap_minutes=30).apply() == 2

    assert sessions(conn) == [1, 1, 1, 2, 2]


def test_each_visitor_is_numbered_separately(conn: Connection) -> None:
    other = uuid.uuid4()
    insert_event(conn, **at(0))
    insert_event(conn, **at(1, other))
    insert_event(conn, **at(100))
    stage(conn)

    assert Sessionizer(conn, gap_minutes=30).apply() == 3

    assert sessions(conn) == [1, 1, 2]


def test_excluded_events_are_not_numbered_and_dont_bridge_a_gap(conn: Connection) -> None:
    insert_event(conn, **at(0))
    insert_event(conn, **at(25, is_bot=True))
    insert_event(conn, **at(50))
    stage(conn)
    BotFilter(conn).apply()

    Sessionizer(conn, gap_minutes=30).apply()

    assert sessions(conn) == [1, None, 2]


def test_a_visit_continues_into_the_next_run(conn: Connection) -> None:
    sessionizer = Sessionizer(conn, gap_minutes=30)
    insert_event(conn, **at(0))
    stage(conn)
    sessionizer.apply()
    conn.execute("delete from public.events")
    insert_event(conn, **at(20))
    stage(conn)

    assert sessionizer.apply() == 0

    assert sessions(conn) == [1]


def test_after_a_long_pause_the_next_run_starts_the_next_visit(conn: Connection) -> None:
    sessionizer = Sessionizer(conn, gap_minutes=30)
    insert_event(conn, **at(0))
    stage(conn)
    sessionizer.apply()
    conn.execute("delete from public.events")
    insert_event(conn, **at(90))
    stage(conn)

    assert sessionizer.apply() == 1

    assert sessions(conn) == [2]


def test_each_visitors_last_event_and_visit_are_remembered(conn: Connection) -> None:
    insert_event(conn, **at(0))
    insert_event(conn, **at(80))
    stage(conn)

    Sessionizer(conn, gap_minutes=30).apply()

    row = require_row(
        conn.execute(
            "select * from analytics.visitor_sessions where visitor_id = %s", (VISITOR,)
        ).fetchone()
    )
    assert row["last_occurred_at"] == NOON + timedelta(minutes=80)
    assert row["session_number"] == 2
