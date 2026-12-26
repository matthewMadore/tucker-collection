"""Page views and visitors per day."""

from typing import ClassVar

from tucker_analytics.marts.mart import Mart


class SiteDailyMart(Mart):
    """Page views and visitors for every day of the period.

    Built from dim_date, so a day without visits is a row of zeros (the
    chart shows quiet days instead of skipping them).
    """

    name: ClassVar[str] = "mart_site_daily"

    def select(self) -> str:
        """Return the daily query."""
        return """
            select d.date,
                   count(f.event_id) filter (where f.event_type = 'page_view') as page_views,
                   count(distinct f.visitor_id) filter (where f.event_type = 'page_view')
                       as visitors
            from analytics.dim_date d
            left join analytics.fact_event f on f.date_key = d.date_key
            where d.date between %(start_date)s and %(end_date)s
            group by d.date"""
