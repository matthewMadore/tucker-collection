"""Tests for tucker_analytics.cli."""

import os
import signal
import threading
from datetime import UTC, datetime

import pytest

from tests.helpers import insert_event, insert_piece, insert_run
from tucker_analytics.cli import main
from tucker_analytics.enums import RunStatus
from tucker_analytics.pipeline import RunExecutor
from tucker_analytics.types import Connection


def test_migrate_creates_the_schema_and_says_how_many_it_applied(
    store: Connection,
    database_url: str,
    monkeypatch: pytest.MonkeyPatch,
    capsys: pytest.CaptureFixture[str],
) -> None:
    monkeypatch.setenv("DATABASE_URL", database_url)

    assert main(["migrate"]) == 0
    first = capsys.readouterr().out
    assert main(["migrate"]) == 0

    assert first.startswith("Applied ") and "Applied 0 migration(s)." not in first
    assert capsys.readouterr().out == "Applied 0 migration(s).\n"


def test_a_command_is_required(capsys: pytest.CaptureFixture[str]) -> None:
    with pytest.raises(SystemExit) as exit_:
        main([])

    assert exit_.value.code == 2
    assert "command" in capsys.readouterr().err


def test_request_asks_for_a_run_once(
    conn: Connection,
    database_url: str,
    monkeypatch: pytest.MonkeyPatch,
    capsys: pytest.CaptureFixture[str],
) -> None:
    monkeypatch.setenv("DATABASE_URL", database_url)

    assert main(["request"]) == 0
    assert main(["request"]) == 0

    output = capsys.readouterr().out.splitlines()
    assert output[0].startswith("Requested run ")
    assert output[1] == "A run is already requested or running."


@pytest.fixture
def env(database_url: str, monkeypatch: pytest.MonkeyPatch) -> None:
    """Point the CLI at the test database, with days in UTC."""
    monkeypatch.setenv("DATABASE_URL", database_url)
    monkeypatch.setenv("ANALYTICS_TIMEZONE", "UTC")


@pytest.mark.usefixtures("env")
def test_run_runs_the_pipeline_here_and_now(
    conn: Connection, capsys: pytest.CaptureFixture[str]
) -> None:
    insert_event(conn, occurred_at=datetime.now(UTC))

    assert main(["run"]) == 0

    (line,) = capsys.readouterr().out.splitlines()
    assert line.startswith("Run ") and line.endswith(" succeeded.")


@pytest.mark.usefixtures("env")
def test_run_exits_with_1_when_the_run_fails(
    conn: Connection, monkeypatch: pytest.MonkeyPatch, capsys: pytest.CaptureFixture[str]
) -> None:
    monkeypatch.setattr(RunExecutor, "execute", lambda self, run: RunStatus.FAILED)

    assert main(["run"]) == 1
    assert capsys.readouterr().out.endswith(" failed.\n")


@pytest.mark.usefixtures("env")
def test_run_leaves_a_run_another_worker_has(
    conn: Connection, capsys: pytest.CaptureFixture[str]
) -> None:
    insert_run(conn, status="running", started_at=datetime.now(UTC))

    assert main(["run"]) == 0
    assert capsys.readouterr().out == "Nothing to run: another worker has the run.\n"


@pytest.mark.usefixtures("env")
def test_status_lists_recent_runs_and_why_they_failed(
    conn: Connection, capsys: pytest.CaptureFixture[str]
) -> None:
    assert main(["status"]) == 0
    assert capsys.readouterr().out == "No runs yet.\n"
    insert_run(conn, status="succeeded", events_read=5, events_loaded=4)
    insert_run(conn, status="failed", failed_check="keys", error="keys: missing")
    insert_run(conn, status="failed", error="RuntimeError: disk full")

    assert main(["status"]) == 0

    lines = capsys.readouterr().out.splitlines()
    assert lines[0].endswith("2026-12-20 12:00  schedule failed     RuntimeError: disk full")
    assert lines[1].endswith("failed     check keys")
    assert lines[2].endswith("succeeded  read 5, loaded 4")


@pytest.mark.usefixtures("env")
def test_worker_migrates_then_runs_until_sigterm(
    store: Connection, capsys: pytest.CaptureFixture[str]
) -> None:
    previous = signal.getsignal(signal.SIGTERM), signal.getsignal(signal.SIGINT)
    threading.Timer(0.5, os.kill, (os.getpid(), signal.SIGTERM)).start()
    try:
        assert main(["worker"]) == 0
    finally:
        signal.signal(signal.SIGTERM, previous[0])
        signal.signal(signal.SIGINT, previous[1])

    migrated = store.execute("select count(*) as n from analytics.migrations").fetchone()
    assert migrated is not None and migrated["n"] > 0


@pytest.mark.usefixtures("env")
def test_sample_adds_events_but_never_in_production(
    conn: Connection, monkeypatch: pytest.MonkeyPatch, capsys: pytest.CaptureFixture[str]
) -> None:
    assert main(["sample", "--visitors", "5"]) == 1
    assert capsys.readouterr().out.startswith("Nothing to visit: ")
    insert_piece(conn)

    assert main(["sample", "--visitors", "5", "--days", "2", "--seed", "1"]) == 0
    assert capsys.readouterr().out.startswith("Added ")

    monkeypatch.setenv("ANALYTICS_ENV", "production")
    before = conn.execute("select count(*) as n from public.events").fetchone()
    assert main(["sample"]) == 1
    after = conn.execute("select count(*) as n from public.events").fetchone()
    assert capsys.readouterr().out.startswith("Refusing: ")
    assert before == after
