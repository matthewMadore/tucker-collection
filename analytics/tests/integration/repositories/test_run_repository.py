"""Tests for tucker_analytics.repositories.run_repository."""

from datetime import timedelta

import pytest

from tests.helpers import NOON, insert_run, run_row
from tucker_analytics.database import connect
from tucker_analytics.enums import RunStatus, RunTrigger
from tucker_analytics.models import RunSummary
from tucker_analytics.repositories import CHANNEL, RunRepository
from tucker_analytics.types import Connection


def test_a_request_is_added_and_wakes_the_worker(conn: Connection, database_url: str) -> None:
    with connect(database_url) as listener:
        listener.execute(f"listen {CHANNEL}")

        run_id = RunRepository(conn).request(RunTrigger.CLI)

        assert run_id is not None
        notices = list(listener.notifies(timeout=2, stop_after=1))
    assert [notice.channel for notice in notices] == [CHANNEL]
    row = run_row(conn, run_id)
    assert (row["trigger"], row["status"]) == ("cli", "requested")


@pytest.mark.parametrize("status", ["requested", "running"])
def test_no_request_is_added_while_a_run_is_active(conn: Connection, status: str) -> None:
    insert_run(conn, status=status)

    assert RunRepository(conn).request(RunTrigger.CLI) is None
    count = conn.execute("select count(*) as n from public.pipeline_runs").fetchone()
    assert count is not None and count["n"] == 1


def test_claiming_takes_the_oldest_request_and_marks_it_running(conn: Connection) -> None:
    older = insert_run(conn, status="failed", requested_at=NOON - timedelta(hours=1))
    conn.execute("update public.pipeline_runs set status = 'requested' where id = %s", (older,))

    run = RunRepository(conn).claim_next()

    assert run is not None
    assert run.id == older
    assert run.status is RunStatus.RUNNING
    assert run.started_at is not None
    assert run_row(conn, older)["status"] == "running"


def test_claiming_with_nothing_requested_returns_none(conn: Connection) -> None:
    insert_run(conn, status="succeeded")

    assert RunRepository(conn).claim_next() is None


def test_a_request_another_worker_holds_is_skipped(conn: Connection, database_url: str) -> None:
    run_id = insert_run(conn)

    with connect(database_url) as other, other.transaction():
        other.execute("select id from public.pipeline_runs where id = %s for update", (run_id,))

        assert RunRepository(conn).claim_next() is None

    assert run_row(conn, run_id)["status"] == "requested"


def test_runs_stuck_running_too_long_are_failed(conn: Connection) -> None:
    stale = insert_run(conn, status="running", started_at=NOON)

    assert RunRepository(conn).fail_stale(minutes=30) == 1

    row = run_row(conn, stale)
    assert row["status"] == "failed"
    assert row["finished_at"] is not None
    assert row["error"] == "interrupted: still running after 30 minutes"


def test_a_run_that_just_started_is_not_stale(conn: Connection) -> None:
    conn.execute(
        """insert into public.pipeline_runs (trigger, status, requested_at, started_at)
           values ('admin', 'running', now(), now())"""
    )

    assert RunRepository(conn).fail_stale(minutes=30) == 0


def test_the_watermark_is_the_last_successful_runs(conn: Connection) -> None:
    runs = RunRepository(conn)
    assert runs.last_watermark() == 0

    insert_run(conn, status="succeeded", watermark_to=40)
    insert_run(conn, status="succeeded", watermark_to=55)
    insert_run(conn, status="failed", watermark_to=90)

    assert runs.last_watermark() == 55


def test_succeeding_records_the_summary(conn: Connection) -> None:
    run_id = insert_run(conn, status="running", started_at=NOON)

    RunRepository(conn).succeed(run_id, RunSummary(10, 25, 15, 12))

    row = run_row(conn, run_id)
    assert row["status"] == "succeeded"
    assert row["finished_at"] is not None
    assert (row["watermark_from"], row["watermark_to"]) == (10, 25)
    assert (row["events_read"], row["events_loaded"]) == (15, 12)


def test_failing_records_the_check_and_a_shortened_error(conn: Connection) -> None:
    run_id = insert_run(conn, status="running", started_at=NOON)

    RunRepository(conn).fail_at_check(run_id, "row_count", "x" * 2000)

    row = run_row(conn, run_id)
    assert row["status"] == "failed"
    assert row["failed_check"] == "row_count"
    assert row["error"] == "x" * 1000


def test_failing_with_an_error_records_no_check(conn: Connection) -> None:
    run_id = insert_run(conn, status="running", started_at=NOON)

    RunRepository(conn).fail_with_error(run_id, "RuntimeError: disk full")

    row = run_row(conn, run_id)
    assert (row["status"], row["failed_check"], row["error"]) == (
        "failed",
        None,
        "RuntimeError: disk full",
    )


def test_only_a_running_run_can_be_finished(conn: Connection) -> None:
    run_id = insert_run(conn)
    runs = RunRepository(conn)

    with pytest.raises(LookupError, match="not running"):
        runs.succeed(run_id, RunSummary(0, 0, 0, 0))
    with pytest.raises(LookupError, match="not running"):
        runs.fail_with_error(run_id, "boom")


def test_recent_runs_come_newest_first_with_their_outcomes(conn: Connection) -> None:
    older = insert_run(conn, status="failed", requested_at=NOON, failed_check="keys")
    newer = insert_run(conn, status="succeeded", requested_at=NOON + timedelta(hours=1))
    runs = RunRepository(conn)

    assert [run.id for run in runs.recent(limit=1)] == [newer]
    assert [(run.id, run.failed_check) for run in runs.recent(limit=5)] == [
        (newer, None),
        (older, "keys"),
    ]
