"""What visitors filter the gallery for."""

from typing import ClassVar

from tucker_analytics.marts.mart import FACTS_IN_WINDOW, Mart


class FilterMart(Mart):
    """How often each Filter menu choice was used, with a label.

    Series are stored by slug and characters as "character:<slug>",
    each labelled with its current name.
    """

    name: ClassVar[str] = "mart_filters"

    def select(self) -> str:
        """Return the filter query."""
        return f"""
            select facts.filter,
                   case facts.filter
                       when 'all' then 'All'
                       when 'sold' then 'Sold'
                       when 'scenes' then 'Scenes'
                       else coalesce(series.name, person.name, facts.filter) end as label,
                   count(*) as uses
            from ({FACTS_IN_WINDOW}) as facts
            left join analytics.dim_series series on series.slug = facts.filter
            left join analytics.dim_character person
                on 'character:' || person.slug = facts.filter
            where facts.event_type = 'filter_used'
            group by facts.filter, series.name, person.name"""
