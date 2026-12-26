"""Tests for tucker_analytics.marts.funnel_mart."""

import uuid

from tests.helpers import build_mart, insert_event, insert_piece
from tucker_analytics.marts import FunnelMart
from tucker_analytics.types import Connection


def test_distinct_visitors_at_each_step(conn: Connection) -> None:
    owl = insert_piece(conn)
    pat, sam = uuid.uuid4(), uuid.uuid4()
    insert_event(conn, visitor_id=pat, art_piece_id=owl)
    insert_event(conn, visitor_id=sam, art_piece_id=owl)
    insert_event(conn, visitor_id=sam, path="/")
    insert_event(
        conn,
        visitor_id=pat,
        event_type="photo_view",
        art_piece_id=owl,
        image_id=1,
        image_position=1,
    )
    insert_event(conn, visitor_id=pat, event_type="ask_clicked", art_piece_id=owl)

    rows = build_mart(conn, FunnelMart())

    assert [(row["step"], row["visitors"]) for row in rows] == [
        ("viewed_piece", 2),
        ("opened_photo", 1),
        ("clicked_ask", 1),
        ("sent_message", 0),
    ]
