"""Tests for tucker_analytics.quality.row_count_check."""

from tests.helpers import CONTEXT, build_all, insert_event
from tucker_analytics.quality import RowCountCheck
from tucker_analytics.types import Connection


def test_every_staged_event_is_excluded_or_loaded(conn: Connection) -> None:
    insert_event(conn)
    insert_event(conn, is_bot=True)
    build_all(conn)

    result = RowCountCheck().run(conn, CONTEXT)

    assert result.passed
    assert result.detail == "staged=2 excluded=1 loaded=1"


def test_a_lost_event_fails(conn: Connection) -> None:
    insert_event(conn)
    insert_event(conn)
    build_all(conn)
    conn.execute(
        """delete from analytics.fact_event
           where event_id = (select min(event_id) from analytics.fact_event)"""
    )

    assert not RowCountCheck().run(conn, CONTEXT).passed
