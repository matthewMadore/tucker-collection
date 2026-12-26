"""Tests for tucker_analytics.pipeline.run_executor."""

from datetime import UTC, datetime, timedelta
from typing import ClassVar

import pytest

from tests.helpers import NOON, insert_event, insert_run, run_row
from tucker_analytics.enums import RunStatus
from tucker_analytics.models import CheckContext, CheckResult, PipelineRun, RunSummary
from tucker_analytics.pipeline import Pipeline, RunExecutor
from tucker_analytics.quality import ALL_CHECKS, Check
from tucker_analytics.settings import Settings
from tucker_analytics.types import Connection


def executor(conn: Connection, settings: Settings) -> RunExecutor:
    return RunExecutor(conn, settings, lambda: NOON)


def test_a_requested_run_is_run_and_recorded(conn: Connection, settings: Settings) -> None:
    last = insert_event(conn)
    run_id = insert_run(conn)

    assert executor(conn, settings).process_pending() == {run_id: RunStatus.SUCCEEDED}

    row = run_row(conn, run_id)
    assert (row["status"], row["watermark_to"], row["events_read"]) == ("succeeded", last, 1)
    assert conn.execute("select 1 from public.stats_snapshots").fetchone() is not None


def test_nothing_requested_does_nothing(conn: Connection, settings: Settings) -> None:
    assert executor(conn, settings).process_pending() == {}


class AlwaysFails(Check):
    """A check that stops every run."""

    name: ClassVar[str] = "always_fails"

    def run(self, conn: Connection, context: CheckContext) -> CheckResult:
        """Fail."""
        return self.result(False, "on purpose")


def test_a_run_stopped_by_a_check_records_the_check(
    conn: Connection, settings: Settings, monkeypatch: pytest.MonkeyPatch
) -> None:
    insert_event(conn)
    run_id = insert_run(conn)
    monkeypatch.setattr(
        "tucker_analytics.pipeline.pipeline.ALL_CHECKS", (*ALL_CHECKS, AlwaysFails())
    )

    assert executor(conn, settings).process_pending() == {run_id: RunStatus.FAILED}

    row = run_row(conn, run_id)
    assert (row["status"], row["failed_check"], row["error"]) == (
        "failed",
        "always_fails",
        "always_fails: on purpose",
    )
    assert conn.execute("select 1 from public.stats_snapshots").fetchone() is None


def test_an_unexpected_error_is_recorded_and_logged(
    conn: Connection,
    settings: Settings,
    monkeypatch: pytest.MonkeyPatch,
    caplog: pytest.LogCaptureFixture,
) -> None:
    def broken(self: Pipeline, run: PipelineRun, now: datetime) -> RunSummary:
        raise RuntimeError("disk full")

    monkeypatch.setattr(Pipeline, "run", broken)
    run_id = insert_run(conn)

    assert executor(conn, settings).process_pending() == {run_id: RunStatus.FAILED}

    row = run_row(conn, run_id)
    assert (row["failed_check"], row["error"]) == (None, "RuntimeError: disk full")
    assert f"run {run_id} failed" in caplog.text


def test_an_interrupted_run_is_failed_so_new_requests_can_run(
    conn: Connection, settings: Settings, caplog: pytest.LogCaptureFixture
) -> None:
    stuck = insert_run(conn, status="running", started_at=datetime.now(UTC) - timedelta(hours=2))

    assert executor(conn, settings).process_pending() == {}

    assert run_row(conn, stuck)["status"] == "failed"
    assert "failed 1 interrupted run(s)" in caplog.text
