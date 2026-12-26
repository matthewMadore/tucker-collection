"""Tests for tucker_analytics.quality.key_check."""

from tests.helpers import CONTEXT, build_all, insert_event, insert_piece
from tucker_analytics.quality import KeyCheck
from tucker_analytics.types import Connection


def test_facts_with_their_days_and_versions_pass(conn: Connection) -> None:
    insert_event(conn, art_piece_id=insert_piece(conn))
    insert_event(conn, art_piece_id=999)
    build_all(conn)

    assert KeyCheck().run(conn, CONTEXT).passed


def test_a_known_piece_without_its_version_fails(conn: Connection) -> None:
    insert_event(conn, art_piece_id=insert_piece(conn))
    build_all(conn)
    conn.execute("update analytics.fact_event set piece_key = null")

    result = KeyCheck().run(conn, CONTEXT)

    assert not result.passed
    assert result.detail == "missing days=0 missing piece versions=1"
