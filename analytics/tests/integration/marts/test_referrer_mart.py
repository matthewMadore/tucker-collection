"""Tests for tucker_analytics.marts.referrer_mart."""

import uuid
from datetime import timedelta

from tests.helpers import NOON, build_mart, insert_event
from tucker_analytics.marts import ReferrerMart
from tucker_analytics.types import Connection


def test_a_visit_counts_for_the_site_it_started_from(conn: Connection) -> None:
    pat = uuid.uuid4()
    insert_event(conn, visitor_id=pat, referrer_host="www.ebay.com")
    insert_event(conn, visitor_id=pat, occurred_at=NOON + timedelta(minutes=2))
    insert_event(conn, referrer_host="www.ebay.com")
    insert_event(conn)

    rows = build_mart(conn, ReferrerMart())

    assert {row["source"]: row["visits"] for row in rows} == {"www.ebay.com": 2, "Direct": 1}
