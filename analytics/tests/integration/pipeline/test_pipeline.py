"""Tests for tucker_analytics.pipeline.pipeline."""

from datetime import timedelta
from typing import ClassVar

import pytest

from tests.helpers import NOON, insert_event, insert_piece, running_run
from tucker_analytics.models import CheckContext, CheckResult, RunSummary
from tucker_analytics.pipeline import Pipeline
from tucker_analytics.quality import ALL_CHECKS, Check, QualityGateError
from tucker_analytics.repositories import RunRepository
from tucker_analytics.settings import Settings
from tucker_analytics.types import Connection


def count(conn: Connection, table: str) -> int:
    row = conn.execute(f"select count(*) as n from {table}").fetchone()
    assert row is not None
    n: int = row["n"]
    return n


def test_a_run_goes_from_new_events_to_a_published_snapshot(
    conn: Connection, settings: Settings
) -> None:
    owl = insert_piece(conn, "Owl")
    insert_event(conn, art_piece_id=owl)
    insert_event(conn, event_type="ask_clicked", art_piece_id=owl)
    last = insert_event(conn, is_bot=True)
    run = running_run(conn)

    summary = Pipeline(conn, settings).run(run, NOON)

    assert summary == RunSummary(
        watermark_from=0, watermark_to=last, events_read=3, events_loaded=2
    )
    snapshot = conn.execute("select * from public.stats_snapshots").fetchone()
    assert snapshot is not None
    assert snapshot["pipeline_run_id"] == run.id
    assert snapshot["published_at"] == NOON
    assert snapshot["payload"]["totals"]["page_views"] == 1
    assert snapshot["payload"]["pieces"][0]["asks"] == 1
    views = conn.execute("select art_piece_id, views from public.art_piece_view_counts")
    assert [(row["art_piece_id"], row["views"]) for row in views] == [(owl, 1)]


def test_the_next_run_reads_only_new_events(conn: Connection, settings: Settings) -> None:
    pipeline = Pipeline(conn, settings)
    insert_event(conn)
    first = running_run(conn)
    RunRepository(conn).succeed(first.id, pipeline.run(first, NOON))
    newest = insert_event(conn, occurred_at=NOON + timedelta(minutes=50))
    second = running_run(conn)

    summary = pipeline.run(second, NOON + timedelta(hours=1))

    assert (summary.events_read, summary.watermark_to) == (1, newest)
    assert count(conn, "analytics.fact_event") == 2
    totals = conn.execute(
        "select payload from public.stats_snapshots order by published_at desc limit 1"
    ).fetchone()
    assert totals is not None and totals["payload"]["totals"]["page_views"] == 2


class AlwaysFails(Check):
    """A check that stops every run."""

    name: ClassVar[str] = "always_fails"

    def run(self, conn: Connection, context: CheckContext) -> CheckResult:
        """Fail."""
        return self.result(False, "on purpose")


def test_a_failed_check_rolls_the_whole_run_back(
    conn: Connection, settings: Settings, monkeypatch: pytest.MonkeyPatch
) -> None:
    insert_event(conn, art_piece_id=insert_piece(conn))
    monkeypatch.setattr(
        "tucker_analytics.pipeline.pipeline.ALL_CHECKS", (*ALL_CHECKS, AlwaysFails())
    )

    with pytest.raises(QualityGateError, match="always_fails"):
        Pipeline(conn, settings).run(running_run(conn), NOON)

    for table in (
        "public.stats_snapshots",
        "analytics.stg_events",
        "analytics.fact_event",
        "analytics.dim_piece",
        "analytics.visitor_sessions",
        "public.art_piece_view_counts",
    ):
        assert count(conn, table) == 0, table
    live = conn.execute(
        """select count(*) as n from information_schema.tables
           where table_schema = 'analytics' and table_name like 'mart\\_%%'"""
    ).fetchone()
    assert live is not None and live["n"] == 0


def test_the_stores_time_zone_decides_the_period(conn: Connection, settings: Settings) -> None:
    insert_event(conn)
    late_evening_in_portland = NOON.replace(hour=5) + timedelta(days=1)
    portland = Settings(database_url=settings.database_url, timezone="America/Los_Angeles")

    Pipeline(conn, portland).run(running_run(conn), late_evening_in_portland)

    snapshot = conn.execute("select payload from public.stats_snapshots").fetchone()
    assert snapshot is not None
    assert snapshot["payload"]["period_end"] == "2026-12-20"
