"""Tests for tucker_analytics.repositories.mart_repository."""

import uuid
from datetime import date

from tests.helpers import go_live, insert_event, insert_piece
from tucker_analytics.repositories import MartRepository
from tucker_analytics.types import Connection


def test_each_mart_is_read_in_the_order_the_page_shows(conn: Connection) -> None:
    busy, quiet = insert_piece(conn, "Busy"), insert_piece(conn, "Quiet")
    for _ in range(3):
        insert_event(conn, art_piece_id=busy, referrer_host="www.ebay.com")
    insert_event(conn, art_piece_id=quiet)
    insert_event(conn, event_type="filter_used", filter="sold", visitor_id=uuid.uuid4())
    go_live(conn)
    marts = MartRepository(conn)

    assert marts.totals()["page_views"] == 4
    assert [row["date"] for row in marts.daily()][-1] == date(2026, 12, 20)
    assert [row["step"] for row in marts.funnel()][0] == "viewed_piece"
    assert [row["name"] for row in marts.pieces(limit=1)] == ["Busy"]
    assert marts.series() == []
    assert [row["label"] for row in marts.filters()] == ["Sold"]
    assert [row["source"] for row in marts.referrers(limit=10)] == ["www.ebay.com", "Direct"]
    assert [row["device_class"] for row in marts.devices()] == ["desktop"]
    assert marts.cover_candidates() == []
