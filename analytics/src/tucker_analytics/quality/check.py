"""One data-quality rule the run must meet before it publishes."""

from abc import ABC, abstractmethod
from typing import ClassVar

from tucker_analytics.database import fetch_one
from tucker_analytics.enums import CheckSeverity
from tucker_analytics.models import CheckContext, CheckResult
from tucker_analytics.rows import Count
from tucker_analytics.types import Connection, Params


class Check(ABC):
    """One data-quality rule the run must meet before it publishes.

    Checks run after the facts are loaded and the marts are built into
    their build tables, and before anything is published (the "audit"
    of write-audit-publish).
    """

    name: ClassVar[str]
    """Short and stable: it's recorded on a run it stops."""

    severity: ClassVar[CheckSeverity] = CheckSeverity.ERROR

    @abstractmethod
    def run(self, conn: Connection, context: CheckContext) -> CheckResult:
        """Return whether the run's data meets the rule."""

    def result(self, passed: bool, detail: str) -> CheckResult:
        """Return this check's result."""
        return CheckResult(self.name, self.severity, passed, detail)

    @staticmethod
    def count(conn: Connection, query: str, params: Params = ()) -> int:
        """Return the number a query selects as ``n``."""
        return fetch_one(conn, Count, query, params).n
