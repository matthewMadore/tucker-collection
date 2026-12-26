"""Columns that must have a value."""

from typing import ClassVar

from tucker_analytics.marts import BUILD_PREFIX
from tucker_analytics.models import CheckContext, CheckResult
from tucker_analytics.quality.check import Check
from tucker_analytics.types import Connection

REQUIRED: tuple[tuple[str, tuple[str, ...]], ...] = (
    (
        "fact_event",
        (
            "event_type",
            "occurred_at",
            "date_key",
            "visitor_id",
            "session_number",
            "session_id",
            "device_class",
        ),
    ),
    (f"{BUILD_PREFIX}mart_site_totals", ("visitors", "visits", "page_views", "orders")),
    (f"{BUILD_PREFIX}mart_site_daily", ("date", "page_views", "visitors")),
    (f"{BUILD_PREFIX}mart_piece_stats", ("piece_id", "name", "views", "sold")),
)
"""Each table and the columns that may never be empty."""


class NullCheck(Check):
    """The columns every fact and mart row needs have a value."""

    name: ClassVar[str] = "nulls"

    def run(self, conn: Connection, context: CheckContext) -> CheckResult:
        """Count rows with an empty required column, per table."""
        problems = []
        for table, columns in REQUIRED:
            empty = " or ".join(f"{column} is null" for column in columns)
            n = self.count(conn, f"select count(*) as n from analytics.{table} where {empty}")
            if n:
                problems.append(f"{table}={n}")
        return self.result(not problems, ", ".join(problems) or "none empty")
