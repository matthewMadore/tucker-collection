"""Piece views and visitors per series."""

from typing import ClassVar

from tucker_analytics.marts.mart import FACTS_IN_WINDOW, Mart


class SeriesStatsMart(Mart):
    """Piece views and visitors per series, for the period.

    A view counts toward the series the piece was in when it was viewed
    (the fact's series), shown by the series' current name.
    """

    name: ClassVar[str] = "mart_series_stats"

    def select(self) -> str:
        """Return the per-series query."""
        return f"""
            select series.series_id, series.name,
                   count(*) as views, count(distinct facts.visitor_id) as visitors
            from ({FACTS_IN_WINDOW}) as facts
            join analytics.dim_series series using (series_id)
            where facts.event_type = 'page_view'
            group by series.series_id, series.name"""
