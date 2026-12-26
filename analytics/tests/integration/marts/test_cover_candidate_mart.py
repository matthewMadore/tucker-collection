"""Tests for tucker_analytics.marts.cover_candidate_mart."""

from decimal import Decimal

from tests.helpers import build_mart, insert_event, insert_piece
from tucker_analytics.marts import CoverCandidateMart
from tucker_analytics.types import Connection


def open_photos(conn: Connection, piece: int, positions: list[int]) -> None:
    for position in positions:
        insert_event(
            conn,
            event_type="photo_view",
            art_piece_id=piece,
            image_id=position + 10,
            image_position=position,
        )


def test_a_non_cover_photo_opened_most_is_suggested(conn: Connection) -> None:
    owl = insert_piece(conn, "Owl")
    open_photos(conn, owl, [0, 2, 2, 1])

    (row,) = build_mart(conn, CoverCandidateMart())

    assert (row["name"], row["image_position"], row["share"], row["photo_opens"]) == (
        "Owl",
        2,
        Decimal("0.5000"),
        4,
    )


def test_too_few_opens_or_too_small_a_share_suggest_nothing(conn: Connection) -> None:
    open_photos(conn, insert_piece(conn, "Few"), [1, 1])
    open_photos(conn, insert_piece(conn, "Spread"), [0, 0, 1, 2, 3])

    assert build_mart(conn, CoverCandidateMart()) == []


def test_when_the_cover_is_opened_most_nothing_is_suggested(conn: Connection) -> None:
    open_photos(conn, insert_piece(conn), [0, 0, 0, 1])

    assert build_mart(conn, CoverCandidateMart()) == []
