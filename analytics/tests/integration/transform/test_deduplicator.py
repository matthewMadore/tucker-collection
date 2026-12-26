"""Tests for tucker_analytics.transform.deduplicator."""

import uuid
from datetime import timedelta

from tests.helpers import NOON, insert_event, stage, staged
from tucker_analytics.transform import BotFilter, Deduplicator
from tucker_analytics.types import Connection

VISITOR = uuid.uuid4()


def at(seconds: float) -> dict[str, object]:
    return {"visitor_id": VISITOR, "occurred_at": NOON + timedelta(seconds=seconds)}


def excluded(conn: Connection) -> list[str | None]:
    return [row["excluded_reason"] for row in staged(conn).values()]


def test_the_same_click_within_the_window_counts_once(conn: Connection) -> None:
    insert_event(conn, event_type="ask_clicked", art_piece_id=4, **at(0))
    insert_event(conn, event_type="ask_clicked", art_piece_id=4, **at(1.5))
    stage(conn)

    assert Deduplicator(conn, window_seconds=2).apply() == 1

    assert excluded(conn) == [None, "duplicate"]


def test_a_quick_series_keeps_only_the_first(conn: Connection) -> None:
    for second in (0, 1, 2):
        insert_event(conn, **at(second))
    stage(conn)

    assert Deduplicator(conn, window_seconds=2).apply() == 2


def test_repeats_outside_the_window_are_kept(conn: Connection) -> None:
    insert_event(conn, **at(0))
    insert_event(conn, **at(3))
    stage(conn)

    assert Deduplicator(conn, window_seconds=2).apply() == 0


def test_different_photos_pieces_filters_or_visitors_are_kept(conn: Connection) -> None:
    insert_event(
        conn, event_type="photo_view", art_piece_id=4, image_id=1, image_position=0, **at(0)
    )
    insert_event(
        conn, event_type="photo_view", art_piece_id=4, image_id=2, image_position=1, **at(0.5)
    )
    insert_event(
        conn, event_type="photo_view", art_piece_id=5, image_id=3, image_position=0, **at(1)
    )
    insert_event(conn, event_type="filter_used", filter="sold", **at(0))
    insert_event(conn, event_type="filter_used", filter="all", **at(0.5))
    insert_event(conn, occurred_at=NOON)
    insert_event(conn, occurred_at=NOON)
    stage(conn)

    assert Deduplicator(conn, window_seconds=2).apply() == 0


def test_bot_events_are_left_out_of_the_comparison(conn: Connection) -> None:
    insert_event(conn, is_bot=True, **at(0))
    insert_event(conn, **at(1))
    stage(conn)
    BotFilter(conn).apply()

    assert Deduplicator(conn, window_seconds=2).apply() == 0

    assert excluded(conn) == ["bot", None]
