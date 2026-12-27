"""Runs claimed runs and records how each went."""

import logging
from collections.abc import Callable
from datetime import datetime

from tucker_analytics.enums import RunStatus
from tucker_analytics.models import PipelineRun
from tucker_analytics.pipeline.pipeline import Pipeline
from tucker_analytics.quality import QualityGateError
from tucker_analytics.repositories import RunRepository
from tucker_analytics.settings import Settings
from tucker_analytics.types import Connection

logger = logging.getLogger(__name__)

type Clock = Callable[[], datetime]


class RunExecutor:
    """Claims requested runs, runs them, and records the outcome.

    A failed run never stops the worker: it's recorded on the run (the
    failed check, or the error) and the next request is handled as
    usual. The pipeline already rolled the failed run back.
    """

    def __init__(self, conn: Connection, settings: Settings, clock: Clock) -> None:
        """Set the connection, the settings and the clock."""
        self._conn = conn
        self._settings = settings
        self._clock = clock
        self._runs = RunRepository(conn)

    def process_pending(self) -> dict[int, RunStatus]:
        """Fail stale runs, then run every requested run, oldest first.

        Returns:
            Each run handled now, and how it ended.
        """
        stale = self._runs.fail_stale(self._settings.stale_run_minutes)
        if stale:
            logger.warning("failed %d interrupted run(s)", stale)
        outcomes: dict[int, RunStatus] = {}
        while (run := self._runs.claim_next()) is not None:
            outcomes[run.id] = self.execute(run)
        return outcomes

    def execute(self, run: PipelineRun) -> RunStatus:
        """Run one claimed run and record how it went."""
        logger.info("run %d started (%s)", run.id, run.trigger)
        try:
            summary = Pipeline(self._conn, self._settings).run(run, self._clock())
        except QualityGateError as error:
            self._runs.fail_at_check(run.id, error.failed.name, str(error))
            logger.error("run %d stopped by check %s", run.id, error.failed.name)
            return RunStatus.FAILED
        except Exception as error:
            self._runs.fail_with_error(run.id, f"{type(error).__name__}: {error}")
            logger.exception("run %d failed", run.id)
            return RunStatus.FAILED
        self._runs.succeed(run.id, summary)
        logger.info("run %d succeeded", run.id)
        return RunStatus.SUCCEEDED
