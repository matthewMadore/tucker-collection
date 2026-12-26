"""A run's data failed a data-quality check."""

from tucker_analytics.models import CheckResult


class QualityGateError(Exception):
    """A run's data failed a data-quality check, so it won't publish.

    Attributes:
        failed: The first check that stopped the run; its name is
            recorded on the run.
        results: Every check's result, for the logs.
    """

    def __init__(self, failed: CheckResult, results: list[CheckResult]) -> None:
        """Set the failing check and all the results."""
        super().__init__(f"{failed.name}: {failed.detail}")
        self.failed = failed
        self.results = results
