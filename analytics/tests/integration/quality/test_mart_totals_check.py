"""Tests for tucker_analytics.quality.mart_totals_check."""

from tests.helpers import CONTEXT, build_all, insert_event
from tucker_analytics.quality import MartTotalsCheck
from tucker_analytics.types import Connection


def test_marts_that_add_up_pass(conn: Connection) -> None:
    insert_event(conn)
    insert_event(conn)
    build_all(conn)

    result = MartTotalsCheck().run(conn, CONTEXT)

    assert (result.passed, result.detail) == (True, "facts=2 daily=2 totals=2")


def test_a_mart_that_doesnt_add_up_fails(conn: Connection) -> None:
    insert_event(conn)
    build_all(conn)
    conn.execute("update analytics.build_mart_site_daily set page_views = page_views + 1")

    assert not MartTotalsCheck().run(conn, CONTEXT).passed
