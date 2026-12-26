"""Tests for tucker_analytics.marts.site_totals_mart."""

import uuid
from datetime import date, timedelta
from decimal import Decimal

from tests.helpers import NOON, build_mart, insert_event
from tucker_analytics.marts import SiteTotalsMart
from tucker_analytics.types import Connection


def test_visitors_visits_page_views_and_orders_for_the_period(conn: Connection) -> None:
    pat, sam = uuid.uuid4(), uuid.uuid4()
    insert_event(conn, visitor_id=pat, occurred_at=NOON)
    insert_event(conn, visitor_id=pat, occurred_at=NOON + timedelta(minutes=5))
    insert_event(conn, visitor_id=pat, occurred_at=NOON - timedelta(days=2))
    insert_event(conn, visitor_id=sam, event_type="filter_used", filter="sold")
    insert_event(conn, is_bot=True)
    insert_event(conn, occurred_at=NOON - timedelta(days=30))
    conn.execute(
        """insert into public.orders (status, placed_at) values
           ('paid', %(noon)s), ('delivered', %(noon)s), ('pending', %(noon)s),
           ('refunded', %(noon)s), ('paid', %(noon)s - interval '30 days')""",
        {"noon": NOON},
    )

    (totals,) = build_mart(conn, SiteTotalsMart())

    assert totals == {
        "period_start": date(2026, 12, 14),
        "period_end": date(2026, 12, 20),
        "visitors": 2,
        "visits": 3,
        "page_views": 3,
        "pages_per_visit": Decimal("1.00"),
        "orders": 2,
    }


def test_an_empty_period_has_zeros_and_no_ratio(conn: Connection) -> None:
    (totals,) = build_mart(conn, SiteTotalsMart())

    assert (totals["visitors"], totals["visits"], totals["page_views"]) == (0, 0, 0)
    assert totals["pages_per_visit"] is None
