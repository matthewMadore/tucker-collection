"""The period's totals."""

from typing import ClassVar

from tucker_analytics.marts.mart import FACTS_IN_WINDOW, Mart

PAID_STATUSES = "('paid', 'fulfilled', 'delivered')"


class SiteTotalsMart(Mart):
    """The period's totals: one row.

    Visitors and visits are distinct counts over the whole period (they
    can't be added up from daily rows: someone visiting on two days is
    one visitor). Orders come from the store's orders, the source of
    truth for money, not from events.
    """

    name: ClassVar[str] = "mart_site_totals"

    def select(self) -> str:
        """Return the totals query."""
        return f"""
            with facts as ({FACTS_IN_WINDOW}),
            counts as (
                select count(distinct visitor_id) as visitors,
                       count(distinct session_id) as visits,
                       count(*) filter (where event_type = 'page_view') as page_views
                from facts)
            select %(start_date)s::date as period_start,
                   %(end_date)s::date as period_end,
                   visitors, visits, page_views,
                   round(page_views::numeric / nullif(visits, 0), 2) as pages_per_visit,
                   (select count(*) from public.orders
                    where status in {PAID_STATUSES}
                      and (placed_at at time zone %(tz)s)::date
                          between %(start_date)s and %(end_date)s) as orders
            from counts"""
