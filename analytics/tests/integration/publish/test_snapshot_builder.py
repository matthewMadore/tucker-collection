"""Tests for tucker_analytics.publish.snapshot_builder."""

import json
import uuid

from tests.helpers import go_live, insert_event, insert_piece, insert_series
from tucker_analytics.publish import SnapshotBuilder
from tucker_analytics.repositories import MartRepository
from tucker_analytics.types import Connection

# Each test round-trips the payload through JSON, as storing it does:
# a Decimal equals its int in Python, so only JSON shows one slipped in.


def test_the_payload_has_every_section_the_stats_page_reads(conn: Connection) -> None:
    owl = insert_piece(conn, "Owl", series_id=insert_series(conn, "The Simpsons"))
    pat, sam = uuid.uuid4(), uuid.uuid4()
    insert_event(
        conn, visitor_id=pat, art_piece_id=owl, referrer_host="www.ebay.com", device_class="mobile"
    )
    insert_event(conn, visitor_id=sam, art_piece_id=owl)
    insert_event(
        conn, visitor_id=pat, event_type="ask_clicked", art_piece_id=owl, device_class="mobile"
    )
    go_live(conn)

    payload = json.loads(json.dumps(SnapshotBuilder(MartRepository(conn)).build()))

    assert payload["schema_version"] == 1
    assert (payload["period_days"], payload["period_start"], payload["period_end"]) == (
        7,
        "2026-12-14",
        "2026-12-20",
    )
    assert payload["totals"] == {
        "visitors": 2,
        "visits": 2,
        "page_views": 2,
        "pages_per_visit": 1.0,
    }
    assert payload["orders"] == 0
    assert payload["daily"][-1] == {"date": "2026-12-20", "page_views": 2, "visitors": 2}
    assert payload["funnel"][2] == {"step": "clicked_ask", "visitors": 1}
    assert payload["pieces"] == [
        {
            "piece_id": owl,
            "name": "Owl",
            "series": "The Simpsons",
            "views": 2,
            "visitors": 2,
            "photo_opens": 0,
            "asks": 1,
            "messages": 0,
            "sold": False,
            "browse_rate": 0.0,
            "ask_rate": 0.5,
        }
    ]
    assert payload["series"] == [{"name": "The Simpsons", "views": 2, "visitors": 2}]
    assert payload["filters"] == []
    assert payload["referrers"] == [
        {"source": "Direct", "visits": 1},
        {"source": "www.ebay.com", "visits": 1},
    ]
    assert payload["devices"] == [
        {"device": "desktop", "visitors": 1, "share": 0.5},
        {"device": "mobile", "visitors": 1, "share": 0.5},
    ]
    assert payload["cover_candidates"] == []


def test_rates_below_the_threshold_stay_empty_and_cover_hints_appear(conn: Connection) -> None:
    owl = insert_piece(conn, "Owl")
    insert_event(conn, art_piece_id=owl)
    for position in (2, 2, 1):
        insert_event(
            conn,
            event_type="photo_view",
            art_piece_id=owl,
            image_id=position,
            image_position=position,
        )
    go_live(conn)

    payload = json.loads(json.dumps(SnapshotBuilder(MartRepository(conn)).build()))

    assert (payload["pieces"][0]["ask_rate"], payload["pieces"][0]["browse_rate"]) == (None, None)
    assert payload["cover_candidates"] == [
        {"piece_id": owl, "name": "Owl", "position": 2, "share": 0.6667, "photo_opens": 3}
    ]
