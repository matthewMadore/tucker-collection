"""Tests for tucker_analytics.quality.freshness_check."""

from dataclasses import replace
from datetime import timedelta

from tests.helpers import CONTEXT, NOON, build_all, insert_event
from tucker_analytics.enums import CheckSeverity
from tucker_analytics.quality import FreshnessCheck
from tucker_analytics.types import Connection


def test_a_recent_event_is_fresh(conn: Connection) -> None:
    insert_event(conn, occurred_at=NOON - timedelta(hours=3))
    build_all(conn)

    result = FreshnessCheck().run(conn, CONTEXT)

    assert (result.passed, result.detail) == (True, "newest event 3.0 hours old")


def test_old_or_no_events_are_only_a_warning(conn: Connection) -> None:
    build_all(conn)
    empty = FreshnessCheck().run(conn, CONTEXT)
    insert_event(conn, occurred_at=NOON - timedelta(days=1))
    build_all(conn)

    stale = FreshnessCheck().run(conn, replace(CONTEXT, now=NOON + timedelta(days=2)))

    assert (empty.passed, empty.detail) == (False, "no events yet")
    assert not stale.passed
    assert empty.severity is stale.severity is CheckSeverity.WARNING
    assert not stale.blocks_publishing
