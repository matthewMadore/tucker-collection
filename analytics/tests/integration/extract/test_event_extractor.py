"""Tests for tucker_analytics.extract.event_extractor."""

import pytest

from tests.helpers import insert_event
from tucker_analytics.extract import EventExtractor, UnsupportedSchemaError
from tucker_analytics.models import ExtractResult
from tucker_analytics.types import Connection


def staged_ids(conn: Connection) -> list[int]:
    rows = conn.execute("select event_id from analytics.stg_events order by event_id").fetchall()
    return [row["event_id"] for row in rows]


def test_only_events_after_the_watermark_are_copied(conn: Connection) -> None:
    first = insert_event(conn)
    second = insert_event(
        conn, event_type="photo_view", art_piece_id=4, image_id=9, image_position=1
    )
    third = insert_event(conn, is_bot=True)

    result = EventExtractor(conn).extract(run_id=3, after=first)

    assert result == ExtractResult(watermark_from=first, watermark_to=third, events_read=2)
    assert staged_ids(conn) == [second, third]
    row = conn.execute(
        "select * from analytics.stg_events where event_id = %s", (second,)
    ).fetchone()
    assert row is not None
    assert (row["event_type"], row["art_piece_id"], row["image_position"], row["run_id"]) == (
        "photo_view",
        4,
        1,
        3,
    )
    assert row["excluded_reason"] is None and row["session_number"] is None


def test_staging_is_replaced_every_run(conn: Connection) -> None:
    first = insert_event(conn)
    extractor = EventExtractor(conn)
    extractor.extract(run_id=1, after=0)
    second = insert_event(conn)

    extractor.extract(run_id=2, after=first)

    assert staged_ids(conn) == [second]


def test_with_nothing_new_the_watermark_stays(conn: Connection) -> None:
    last = insert_event(conn)

    result = EventExtractor(conn).extract(run_id=1, after=last)

    assert result == ExtractResult(watermark_from=last, watermark_to=last, events_read=0)
    assert staged_ids(conn) == []


def test_events_in_an_unknown_format_stop_the_run(conn: Connection) -> None:
    insert_event(conn)
    insert_event(conn, schema_version=2)

    with pytest.raises(UnsupportedSchemaError, match="schema version 2"):
        EventExtractor(conn).extract(run_id=1, after=0)

    assert staged_ids(conn) == []


def test_an_old_event_in_an_unknown_format_is_already_loaded_and_ignored(conn: Connection) -> None:
    old = insert_event(conn, schema_version=2)
    new = insert_event(conn)

    EventExtractor(conn).extract(run_id=1, after=old)

    assert staged_ids(conn) == [new]
