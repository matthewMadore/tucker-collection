"""The long-running process that handles run requests."""

import logging
from time import monotonic

from tucker_analytics.pipeline.run_executor import RunExecutor
from tucker_analytics.repositories import CHANNEL
from tucker_analytics.types import Connection

logger = logging.getLogger(__name__)

WAIT_SLICE_SECONDS = 1.0
"""How often a wait checks whether the worker was asked to stop."""


class Worker:
    """Handles run requests as they arrive, until stopped.

    The store NOTIFYs when it requests a run (hourly, or an admin's
    button), which wakes the worker at once. It also checks every
    ``poll_seconds`` anyway, so a missed notification (the worker was
    restarting) only delays a run, never loses it.
    """

    def __init__(self, conn: Connection, executor: RunExecutor, poll_seconds: float) -> None:
        """Set the connection, the executor and the poll interval."""
        self._conn = conn
        self._executor = executor
        self._poll_seconds = poll_seconds
        self._stopping = False

    def stop(self) -> None:
        """Finish the current run, if any, then stop (on SIGTERM)."""
        self._stopping = True

    def run(self) -> None:
        """Handle requests until stopped."""
        self._listen()
        while not self._stopping:
            self._executor.process_pending()
            self._wait()
        logger.info("worker stopped")

    def run_cycles(self, count: int) -> None:
        """Check for requests ``count`` times, or until stopped.

        For tests: the real worker uses run().
        """
        self._listen()
        for cycle in range(count):
            if self._stopping:
                break
            self._executor.process_pending()
            if cycle < count - 1:
                self._wait()

    def _listen(self) -> None:
        """Start receiving the store's run notifications."""
        self._conn.execute(f"listen {CHANNEL}")
        logger.info("worker listening on %s", CHANNEL)

    def _wait(self) -> None:
        """Wait for a notification, the poll interval, or a stop."""
        deadline = monotonic() + self._poll_seconds
        while not self._stopping and (left := deadline - monotonic()) > 0:
            for _ in self._conn.notifies(timeout=min(left, WAIT_SLICE_SECONDS), stop_after=1):
                return
