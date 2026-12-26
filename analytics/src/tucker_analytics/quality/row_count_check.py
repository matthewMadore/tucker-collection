"""Every event read is accounted for."""

from typing import ClassVar

from tucker_analytics.models import CheckContext, CheckResult
from tucker_analytics.quality.check import Check
from tucker_analytics.types import Connection


class RowCountCheck(Check):
    """Every event read is either loaded or excluded, none lost.

    staged = excluded (bots, double-fires) + loaded into facts. If the
    two sides differ, an event went missing between steps (or was
    loaded twice), so nothing is published.
    """

    name: ClassVar[str] = "row_count"

    def run(self, conn: Connection, context: CheckContext) -> CheckResult:
        """Compare staged events with excluded plus loaded ones."""
        staged = self.count(conn, "select count(*) as n from analytics.stg_events")
        excluded = self.count(
            conn,
            "select count(*) as n from analytics.stg_events where excluded_reason is not null",
        )
        loaded = self.count(
            conn,
            "select count(*) as n from analytics.fact_event where run_id = %s",
            (context.run_id,),
        )
        return self.result(
            staged == excluded + loaded,
            f"staged={staged} excluded={excluded} loaded={loaded}",
        )
