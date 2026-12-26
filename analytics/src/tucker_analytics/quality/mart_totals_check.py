"""The marts' page views add up to the facts."""

from typing import ClassVar

from tucker_analytics.marts import BUILD_PREFIX
from tucker_analytics.models import CheckContext, CheckResult
from tucker_analytics.quality.check import Check
from tucker_analytics.types import Connection


class MartTotalsCheck(Check):
    """The marts' page views add up to the facts in the period.

    The daily mart summed over the period, and the totals mart, must
    both equal the page_view facts in the period: a join or filter
    mistake in a mart shows up here before visitors see it.
    """

    name: ClassVar[str] = "mart_totals"

    def run(self, conn: Connection, context: CheckContext) -> CheckResult:
        """Compare the marts' page views with the facts'."""
        params = context.window.params()
        facts = self.count(
            conn,
            """select count(*) as n from analytics.fact_event
               where event_type = 'page_view'
                 and date_key between %(start_key)s and %(end_key)s""",
            params,
        )
        daily = self.count(
            conn,
            f"""select coalesce(sum(page_views), 0) as n
                from analytics.{BUILD_PREFIX}mart_site_daily""",
        )
        totals = self.count(
            conn,
            f"""select coalesce(sum(page_views), 0) as n
                from analytics.{BUILD_PREFIX}mart_site_totals""",
        )
        return self.result(
            facts == daily == totals,
            f"facts={facts} daily={daily} totals={totals}",
        )
