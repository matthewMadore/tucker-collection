"""The outcome of one data-quality check."""

from dataclasses import dataclass

from tucker_analytics.enums import CheckSeverity


@dataclass(frozen=True)
class CheckResult:
    """The outcome of one data-quality check.

    Attributes:
        name: The check's name, recorded on a run it stopped.
        severity: Whether failing stops the run.
        passed: Whether the data met the rule.
        detail: What was found, without personal data.
    """

    name: str
    severity: CheckSeverity
    passed: bool
    detail: str

    @property
    def blocks_publishing(self) -> bool:
        """Return whether this result stops the run."""
        return not self.passed and self.severity is CheckSeverity.ERROR
