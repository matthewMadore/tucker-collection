"""Tests for tucker_analytics.pipeline.worker."""

import threading
from time import monotonic

from tests.helpers import NOON, column
from tucker_analytics.database import connect
from tucker_analytics.enums import RunTrigger
from tucker_analytics.pipeline import RunExecutor, Worker
from tucker_analytics.repositories import RunRepository
from tucker_analytics.settings import Settings
from tucker_analytics.types import Connection


def worker(conn: Connection, settings: Settings, poll_seconds: float) -> Worker:
    return Worker(conn, RunExecutor(conn, settings, lambda: NOON), poll_seconds)


def statuses(conn: Connection) -> list[str]:
    return column(conn, str, "select status from public.pipeline_runs")


def request_from_the_store(database_url: str) -> None:
    with connect(database_url) as store:
        RunRepository(store).request(RunTrigger.ADMIN)


def test_a_request_wakes_the_worker_without_waiting_for_the_poll(
    conn: Connection, settings: Settings, database_url: str
) -> None:
    threading.Timer(0.3, request_from_the_store, (database_url,)).start()
    started = monotonic()

    worker(conn, settings, poll_seconds=30).run_cycles(2)

    assert monotonic() - started < 10
    assert statuses(conn) == ["succeeded"]


def test_without_a_notification_the_worker_checks_again_after_the_poll(
    conn: Connection, settings: Settings
) -> None:
    started = monotonic()

    worker(conn, settings, poll_seconds=0.2).run_cycles(3)

    assert monotonic() - started >= 0.4
    assert statuses(conn) == []


def test_stopping_ends_a_wait_and_the_worker(conn: Connection, settings: Settings) -> None:
    runner = worker(conn, settings, poll_seconds=30)
    threading.Timer(0.3, runner.stop).start()
    started = monotonic()

    runner.run()

    assert monotonic() - started < 5


def test_a_stopped_worker_checks_no_more(
    conn: Connection, settings: Settings, database_url: str
) -> None:
    request_from_the_store(database_url)
    runner = worker(conn, settings, poll_seconds=30)
    runner.stop()

    runner.run_cycles(5)

    assert statuses(conn) == ["requested"]
