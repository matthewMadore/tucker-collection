"""Tests for tucker_analytics.sample.sample_event_generator."""

import random
from collections import Counter
from datetime import timedelta

import pytest

from tests.helpers import (
    NOON,
    insert_character,
    insert_image,
    insert_piece,
    running_run,
    snapshots,
)
from tucker_analytics.database import fetch_all
from tucker_analytics.pipeline import Pipeline
from tucker_analytics.sample import SampleEventGenerator
from tucker_analytics.sample.sample_event import SampleEvent
from tucker_analytics.settings import Settings
from tucker_analytics.types import Connection


@pytest.fixture
def gallery(conn: Connection) -> dict[int, list[int]]:
    """Three published pieces with some photos, and a character."""
    insert_character(conn, "Sideshow Bob")
    pieces = {}
    for name, photos in (("Owl", 3), ("Fox", 1), ("Bare", 0)):
        piece = insert_piece(conn, name)
        pieces[piece] = [insert_image(conn, piece, position) for position in range(photos)]
    return pieces


def events(conn: Connection) -> list[SampleEvent]:
    columns = ", ".join(SampleEvent.columns())
    return fetch_all(
        conn, SampleEvent, f"select {columns} from public.events order by occurred_at, event_uuid"
    )


def test_visits_look_like_real_traffic(conn: Connection, gallery: dict[int, list[int]]) -> None:
    written = SampleEventGenerator(conn, random.Random(7)).generate(
        visitors=200, days=30, now=NOON
    )

    rows = events(conn)
    assert written == len(rows) > 200
    assert all(NOON - timedelta(days=31) <= row.occurred_at <= NOON for row in rows)
    types = Counter(row.event_type for row in rows)
    assert set(types) == {"page_view", "photo_view", "filter_used", "ask_clicked", "contact_sent"}
    assert types["page_view"] > types["photo_view"] > types["ask_clicked"]
    assert 0 < sum(row.is_bot for row in rows) < len(rows) / 4
    assert {row.device_class for row in rows} == {"mobile", "desktop", "tablet"}
    for row in rows:
        if row.event_type == "photo_view":
            assert row.art_piece_id is not None and row.image_position is not None
            assert gallery[row.art_piece_id][row.image_position] == row.image_id
        if row.event_type == "filter_used":
            assert row.filter in {"all", "character:sideshow-bob", "sold"}


def test_the_same_seed_writes_the_same_events(
    conn: Connection, gallery: dict[int, list[int]]
) -> None:
    SampleEventGenerator(conn, random.Random(3)).generate(visitors=20, days=7, now=NOON)
    first = events(conn)
    conn.execute("delete from public.events")

    SampleEventGenerator(conn, random.Random(3)).generate(visitors=20, days=7, now=NOON)

    assert events(conn) == first


def test_the_pipeline_cleans_and_publishes_sample_events(
    conn: Connection, settings: Settings, gallery: dict[int, list[int]]
) -> None:
    SampleEventGenerator(conn, random.Random(11)).generate(visitors=300, days=7, now=NOON)

    summary = Pipeline(conn, settings).run(running_run(conn), NOON)

    assert 0 < summary.events_loaded < summary.events_read
    (snapshot,) = snapshots(conn)
    assert snapshot.payload["totals"]["visitors"] > 100
    assert {piece["piece_id"] for piece in snapshot.payload["pieces"]} == set(gallery)


def test_an_empty_gallery_has_nothing_to_visit(conn: Connection) -> None:
    insert_piece(conn, status="draft")

    with pytest.raises(LookupError, match="no published pieces"):
        SampleEventGenerator(conn, random.Random()).generate(visitors=5, days=1, now=NOON)
