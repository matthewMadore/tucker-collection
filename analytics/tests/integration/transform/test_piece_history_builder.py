"""Tests for tucker_analytics.transform.piece_history_builder."""

from datetime import datetime, timedelta

from tests.helpers import NOON, insert_piece, insert_series
from tucker_analytics.models import HistoryChange
from tucker_analytics.transform import PieceHistoryBuilder
from tucker_analytics.types import Connection, Row

LATER = NOON + timedelta(hours=1)


def versions(conn: Connection, piece_id: int) -> list[Row]:
    rows = conn.execute(
        """select price_cents, status, valid_from, valid_to, is_current
           from analytics.dim_piece where piece_id = %s order by piece_key""",
        (piece_id,),
    )
    return list(rows)


def test_a_new_piece_gets_a_first_version_valid_from_the_beginning(conn: Connection) -> None:
    piece = insert_piece(conn, price_cents=25000)

    assert PieceHistoryBuilder(conn).build(NOON) == HistoryChange(closed=0, opened=1)

    assert versions(conn, piece) == [
        {
            "price_cents": 25000,
            "status": "published",
            "valid_from": datetime.min.replace(tzinfo=NOON.tzinfo),
            "valid_to": None,
            "is_current": True,
        }
    ]


def test_an_unchanged_piece_keeps_its_version(conn: Connection) -> None:
    insert_piece(conn)
    builder = PieceHistoryBuilder(conn)
    builder.build(NOON)

    assert builder.build(LATER) == HistoryChange(closed=0, opened=0)


def test_a_change_closes_the_version_and_opens_a_new_one(conn: Connection) -> None:
    piece = insert_piece(conn, price_cents=25000)
    builder = PieceHistoryBuilder(conn)
    builder.build(NOON)
    conn.execute(
        "update public.art_pieces set price_cents = 20000, status = 'sold' where id = %s",
        (piece,),
    )

    assert builder.build(LATER) == HistoryChange(closed=1, opened=1)

    first, second = versions(conn, piece)
    assert (first["price_cents"], first["valid_to"], first["is_current"]) == (25000, LATER, False)
    assert (second["price_cents"], second["status"]) == (20000, "sold")
    assert (second["valid_from"], second["valid_to"], second["is_current"]) == (LATER, None, True)


def test_every_tracked_column_counts_as_a_change(conn: Connection) -> None:
    piece = insert_piece(conn)
    builder = PieceHistoryBuilder(conn)
    builder.build(NOON)

    conn.execute("update public.art_pieces set name = 'Renamed' where id = %s", (piece,))
    assert builder.build(LATER).opened == 1

    series = insert_series(conn, "The Simpsons")
    conn.execute("update public.art_pieces set series_id = %s where id = %s", (series, piece))
    assert builder.build(LATER + timedelta(hours=1)).opened == 1

    conn.execute("update public.art_pieces set gallery_position = 2 where id = %s", (piece,))
    assert builder.build(LATER + timedelta(hours=2)).opened == 1

    conn.execute("update public.art_pieces set is_scene = true where id = %s", (piece,))
    assert builder.build(LATER + timedelta(hours=3)).opened == 1


def test_a_piece_deleted_in_the_store_is_closed_but_kept(conn: Connection) -> None:
    piece = insert_piece(conn)
    builder = PieceHistoryBuilder(conn)
    builder.build(NOON)
    conn.execute("delete from public.art_pieces where id = %s", (piece,))

    assert builder.build(LATER) == HistoryChange(closed=1, opened=0)

    (only,) = versions(conn, piece)
    assert (only["valid_to"], only["is_current"]) == (LATER, False)
