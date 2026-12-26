"""Facts point at dimension rows that exist."""

from typing import ClassVar

from tucker_analytics.models import CheckContext, CheckResult
from tucker_analytics.quality.check import Check
from tucker_analytics.types import Connection


class KeyCheck(Check):
    """The run's facts point at dimension rows that exist.

    Every fact needs its day in dim_date. A fact about a piece the
    pipeline knows (it has versions in dim_piece) must point at one of
    those versions; a piece it never saw (deleted before the first run)
    may have no key.
    """

    name: ClassVar[str] = "keys"

    def run(self, conn: Connection, context: CheckContext) -> CheckResult:
        """Count the run's facts with a missing day or piece version."""
        days = self.count(
            conn,
            """select count(*) as n from analytics.fact_event f
               where f.run_id = %s
                 and not exists (
                     select 1 from analytics.dim_date d where d.date_key = f.date_key)""",
            (context.run_id,),
        )
        pieces = self.count(
            conn,
            """select count(*) as n from analytics.fact_event f
               where f.run_id = %s and f.piece_key is null
                 and exists (select 1 from analytics.dim_piece p
                             where p.piece_id = f.art_piece_id)""",
            (context.run_id,),
        )
        return self.result(
            days == 0 and pieces == 0,
            f"missing days={days} missing piece versions={pieces}",
        )
