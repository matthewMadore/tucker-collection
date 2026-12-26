"""Tests for tucker_analytics.marts.series_stats_mart."""

import uuid

from tests.helpers import build_mart, insert_event, insert_piece, insert_series
from tucker_analytics.marts import SeriesStatsMart
from tucker_analytics.types import Connection


def test_piece_views_and_visitors_per_series(conn: Connection) -> None:
    simpsons = insert_series(conn, "The Simpsons")
    rugrats = insert_series(conn, "Rugrats")
    homer = insert_piece(conn, "Homer", series_id=simpsons)
    tommy = insert_piece(conn, "Tommy", series_id=rugrats)
    pat = uuid.uuid4()
    insert_event(conn, visitor_id=pat, art_piece_id=homer)
    insert_event(conn, visitor_id=pat, art_piece_id=homer, event_type="ask_clicked")
    insert_event(conn, art_piece_id=homer)
    insert_event(conn, art_piece_id=tommy)

    rows = build_mart(conn, SeriesStatsMart())

    assert [(row["name"], row["views"], row["visitors"]) for row in rows] == [
        ("The Simpsons", 2, 2),
        ("Rugrats", 1, 1),
    ]
