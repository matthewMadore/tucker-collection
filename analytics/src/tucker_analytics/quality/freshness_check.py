"""The newest event is recent."""

from datetime import timedelta
from typing import ClassVar

from tucker_analytics.database import fetch_one
from tucker_analytics.enums import CheckSeverity
from tucker_analytics.models import CheckContext, CheckResult
from tucker_analytics.quality.check import Check
from tucker_analytics.rows import NewestEvent
from tucker_analytics.types import Connection


class FreshnessCheck(Check):
    """The newest event is less than ``freshness_days`` old.

    A warning, not an error: a quiet couple of days is possible on a
    small site. But it's also how a broken collector (the store stopped
    recording events) would show up, so it's logged on every run.
    """

    name: ClassVar[str] = "freshness"
    severity: ClassVar[CheckSeverity] = CheckSeverity.WARNING

    def run(self, conn: Connection, context: CheckContext) -> CheckResult:
        """Compare the newest fact's time with the run's."""
        newest = fetch_one(
            conn, NewestEvent, "select max(occurred_at) as newest from analytics.fact_event"
        ).newest
        if newest is None:
            return self.result(False, "no events yet")
        age = context.now - newest
        return self.result(
            age < timedelta(days=context.freshness_days),
            f"newest event {age.total_seconds() / 3600:.1f} hours old",
        )
