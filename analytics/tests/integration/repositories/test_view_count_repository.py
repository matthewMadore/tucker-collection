"""Tests for tucker_analytics.repositories.view_count_repository."""

from datetime import timedelta

from tests.helpers import NOON, go_live, insert_event, insert_piece, int_value
from tucker_analytics.repositories import ViewCountRepository
from tucker_analytics.types import Connection


def counts(conn: Connection) -> dict[int, tuple[int, int]]:
    rows = conn.execute("select art_piece_id, views, visitors from public.art_piece_view_counts")
    return {
        int_value(row["art_piece_id"]): (int_value(row["views"]), int_value(row["visitors"]))
        for row in rows
    }


def test_counts_are_replaced_with_the_live_marts(conn: Connection) -> None:
    owl, fox, unviewed = insert_piece(conn, "Owl"), insert_piece(conn, "Fox"), insert_piece(conn)
    insert_event(conn, art_piece_id=owl)
    insert_event(conn, art_piece_id=owl)
    insert_event(conn, art_piece_id=fox)
    insert_event(conn, event_type="ask_clicked", art_piece_id=unviewed)
    conn.execute(
        """insert into public.art_piece_view_counts values (%s, 99, 99, %s)""",
        (unviewed, NOON - timedelta(hours=1)),
    )
    go_live(conn)

    assert ViewCountRepository(conn).replace(NOON) == 2

    assert counts(conn) == {owl: (2, 2), fox: (1, 1)}
    row = conn.execute("select distinct published_at from public.art_piece_view_counts").fetchone()
    assert row is not None and row["published_at"] == NOON


def test_a_piece_deleted_from_the_store_gets_no_count(conn: Connection) -> None:
    owl = insert_piece(conn, "Owl")
    insert_event(conn, art_piece_id=owl)
    go_live(conn)
    conn.execute("update analytics.mart_piece_stats set piece_id = 999")

    assert ViewCountRepository(conn).replace(NOON) == 0
