"""Decides whether a run may publish."""

import logging
from collections.abc import Sequence

from tucker_analytics.models import CheckContext, CheckResult
from tucker_analytics.quality.check import Check
from tucker_analytics.quality.quality_gate_error import QualityGateError
from tucker_analytics.types import Connection

logger = logging.getLogger(__name__)


class QualityGate:
    """Runs every check and decides whether the run may publish.

    Every check runs (so the logs show the whole picture), then the
    gate raises if any ERROR check failed. Failed warnings are logged
    and don't stop anything.
    """

    def __init__(self, checks: Sequence[Check]) -> None:
        """Set the checks to run, in order."""
        self._checks = checks

    def evaluate(self, conn: Connection, context: CheckContext) -> list[CheckResult]:
        """Run every check and return the results.

        Raises:
            QualityGateError: An ERROR check failed.
        """
        results = [check.run(conn, context) for check in self._checks]
        for result in results:
            if result.passed:
                logger.info("check %s passed: %s", result.name, result.detail)
            else:
                logger.warning(
                    "check %s failed (%s): %s", result.name, result.severity, result.detail
                )
        blocking = [result for result in results if result.blocks_publishing]
        if blocking:
            raise QualityGateError(blocking[0], results)
        return results
