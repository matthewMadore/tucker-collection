"""One data-quality rule the run must meet before it publishes."""

from abc import ABC, abstractmethod
from collections.abc import Mapping, Sequence
from typing import Any, ClassVar

from tucker_analytics.database import require_row
from tucker_analytics.enums import CheckSeverity
from tucker_analytics.models import CheckContext, CheckResult
from tucker_analytics.types import Connection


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
    def count(
        conn: Connection,
        query: str,
        params: Sequence[Any] | Mapping[str, Any] | None = None,
    ) -> int:
        """Return the number a query selects as ``n``."""
        row = require_row(conn.execute(query, params).fetchone())
        n: int = row["n"]
        return n
