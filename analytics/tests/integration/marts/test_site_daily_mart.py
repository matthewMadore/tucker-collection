"""Tests for tucker_analytics.marts.site_daily_mart."""

import uuid
from datetime import date, timedelta

from tests.helpers import NOON, build_mart, insert_event
from tucker_analytics.marts import SiteDailyMart
from tucker_analytics.types import Connection


def test_every_day_has_a_row_and_quiet_days_are_zero(conn: Connection) -> None:
    pat = uuid.uuid4()
    insert_event(conn, visitor_id=pat)
    insert_event(conn, visitor_id=pat, occurred_at=NOON + timedelta(hours=1))
    insert_event(conn)
    insert_event(conn, event_type="filter_used", filter="all")
    insert_event(conn, occurred_at=NOON - timedelta(days=3))

    rows = build_mart(conn, SiteDailyMart())

    assert [row["date"] for row in rows] == [date(2026, 12, 14) + timedelta(d) for d in range(7)]
    by_day = {row["date"]: (row["page_views"], row["visitors"]) for row in rows}
    assert by_day[date(2026, 12, 20)] == (3, 2)
    assert by_day[date(2026, 12, 17)] == (1, 1)
    assert by_day[date(2026, 12, 15)] == (0, 0)
