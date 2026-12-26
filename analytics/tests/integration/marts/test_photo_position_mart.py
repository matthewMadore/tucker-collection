"""Tests for tucker_analytics.marts.photo_position_mart."""

from decimal import Decimal

from tests.helpers import build_mart, insert_event, insert_piece
from tucker_analytics.marts import PhotoPositionMart
from tucker_analytics.types import Connection


def test_opens_and_share_per_position(conn: Connection) -> None:
    owl = insert_piece(conn)
    for position in (0, 1, 1, 1):
        insert_event(
            conn,
            event_type="photo_view",
            art_piece_id=owl,
            image_id=position + 10,
            image_position=position,
        )

    rows = build_mart(conn, PhotoPositionMart())

    assert [(row["image_position"], row["opens"], row["share"]) for row in rows] == [
        (0, 1, Decimal("0.2500")),
        (1, 3, Decimal("0.7500")),
    ]
