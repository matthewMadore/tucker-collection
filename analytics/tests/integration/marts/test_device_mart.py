"""Tests for tucker_analytics.marts.device_mart."""

import uuid
from decimal import Decimal

from tests.helpers import build_mart, insert_event
from tucker_analytics.marts import DeviceMart
from tucker_analytics.types import Connection


def test_visitors_and_share_per_device(conn: Connection) -> None:
    pat = uuid.uuid4()
    insert_event(conn, visitor_id=pat, device_class="mobile")
    insert_event(
        conn, visitor_id=pat, device_class="mobile", event_type="filter_used", filter="all"
    )
    insert_event(conn, device_class="mobile")
    insert_event(conn, device_class="desktop")

    rows = build_mart(conn, DeviceMart())

    assert {row["device_class"]: (row["visitors"], row["share"]) for row in rows} == {
        "desktop": (1, Decimal("0.3333")),
        "mobile": (2, Decimal("0.6667")),
    }
