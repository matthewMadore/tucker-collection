"""Tests for tucker_analytics.quality.current_version_check."""

from tests.helpers import CONTEXT, build_all, insert_piece
from tucker_analytics.quality import CurrentVersionCheck
from tucker_analytics.types import Connection


def test_one_current_version_per_piece_passes(conn: Connection) -> None:
    insert_piece(conn)
    build_all(conn)

    assert CurrentVersionCheck().run(conn, CONTEXT).passed


def test_a_piece_without_a_current_version_fails(conn: Connection) -> None:
    insert_piece(conn)
    build_all(conn)
    conn.execute("update analytics.dim_piece set is_current = false")

    result = CurrentVersionCheck().run(conn, CONTEXT)

    assert not result.passed
    assert result.detail == "pieces without one current version=1"
