"""Tests for tucker_analytics.quality.null_check."""

from tests.helpers import CONTEXT, build_all, insert_event, insert_piece
from tucker_analytics.quality import NullCheck
from tucker_analytics.types import Connection


def test_complete_rows_pass(conn: Connection) -> None:
    insert_event(conn, art_piece_id=insert_piece(conn))
    build_all(conn)

    result = NullCheck().run(conn, CONTEXT)

    assert (result.passed, result.detail) == (True, "none empty")


def test_an_empty_required_column_fails_and_names_the_table(conn: Connection) -> None:
    insert_event(conn, art_piece_id=insert_piece(conn))
    build_all(conn)
    conn.execute("update analytics.build_mart_piece_stats set name = null")

    result = NullCheck().run(conn, CONTEXT)

    assert not result.passed
    assert result.detail == "build_mart_piece_stats=1"
