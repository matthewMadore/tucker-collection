"""Tests for tucker_analytics.marts.piece_stats_mart."""

import uuid
from decimal import Decimal

from tests.helpers import build_mart, insert_event, insert_piece, insert_series
from tucker_analytics.marts import PieceStatsMart
from tucker_analytics.types import Connection


def test_each_pieces_activity_and_rates(conn: Connection) -> None:
    series = insert_series(conn, "The Simpsons")
    owl = insert_piece(conn, "Owl storyboard", series_id=series)
    pat, sam = uuid.uuid4(), uuid.uuid4()
    for visitor in (pat, sam):
        insert_event(conn, visitor_id=visitor, art_piece_id=owl)
    insert_event(
        conn,
        visitor_id=pat,
        event_type="photo_view",
        art_piece_id=owl,
        image_id=1,
        image_position=1,
    )
    insert_event(conn, visitor_id=pat, event_type="ask_clicked", art_piece_id=owl)
    insert_event(conn, visitor_id=pat, event_type="contact_sent", art_piece_id=owl)

    (row,) = build_mart(conn, PieceStatsMart())

    assert row == {
        "piece_id": owl,
        "name": "Owl storyboard",
        "series_name": "The Simpsons",
        "views": 2,
        "visitors": 2,
        "photo_opens": 1,
        "asks": 1,
        "messages": 1,
        "sold": False,
        "browse_rate": Decimal("0.5000"),
        "ask_rate": Decimal("0.5000"),
    }


def test_rates_wait_for_enough_visitors(conn: Connection) -> None:
    owl = insert_piece(conn)
    insert_event(conn, art_piece_id=owl)

    (row,) = build_mart(conn, PieceStatsMart())

    assert (row["browse_rate"], row["ask_rate"]) == (None, None)


def test_sold_comes_from_the_status_or_a_paid_order(conn: Connection) -> None:
    by_status = insert_piece(conn, "Sold by status", status="sold")
    by_order = insert_piece(conn, "Sold by order")
    voided = insert_piece(conn, "Voided order")
    for piece in (by_status, by_order, voided):
        insert_event(conn, art_piece_id=piece)
    conn.execute(
        """with paid as (insert into public.orders (status) values ('paid') returning id)
           insert into public.order_items (order_id, art_piece_id, voided_at)
           select id, %s, null from paid union all select id, %s, now() from paid""",
        (by_order, voided),
    )

    rows = build_mart(conn, PieceStatsMart())

    assert {row["name"]: row["sold"] for row in rows} == {
        "Sold by status": True,
        "Sold by order": True,
        "Voided order": False,
    }


def test_pieces_deleted_from_the_store_are_left_out(conn: Connection) -> None:
    insert_event(conn, art_piece_id=999)

    assert build_mart(conn, PieceStatsMart()) == []
