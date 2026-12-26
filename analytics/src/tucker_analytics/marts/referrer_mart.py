"""Where visits come from."""

from typing import ClassVar

from tucker_analytics.marts.mart import FACTS_IN_WINDOW, Mart


class ReferrerMart(Mart):
    """Visits by the site they came from ("Direct" when none).

    A visit's source is the referrer on its first event; later pages in
    the same visit came from this site.
    """

    name: ClassVar[str] = "mart_referrers"

    def select(self) -> str:
        """Return the referrer query."""
        return f"""
            with first_events as (
                select distinct on (session_id) session_id, referrer_host
                from ({FACTS_IN_WINDOW}) as facts
                order by session_id, occurred_at, event_id)
            select coalesce(referrer_host, 'Direct') as source, count(*) as visits
            from first_events
            group by 1"""
