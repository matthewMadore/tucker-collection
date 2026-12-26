"""Fills the date dimension."""

from datetime import date

from tucker_analytics.types import Connection


class DateDimensionBuilder:
    """Fills analytics.dim_date with every day the facts and marts need.

    Days are in the store's time zone, so an evening visit in Portland
    counts on that day, not the next day in UTC. It covers the Stats
    page's whole period (so quiet days show as zero) and any older day
    an event in staging fell on.
    """

    def __init__(self, conn: Connection, timezone: str) -> None:
        """Set the connection and the store's time zone."""
        self._conn = conn
        self._timezone = timezone

    def build(self, today: date, period_days: int) -> int:
        """Add the missing days and return how many were added.

        Args:
            today: The current day in the store's time zone.
            period_days: How many days the Stats page covers.
        """
        cursor = self._conn.execute(
            """with bounds as (
                   select least(
                       %(today)s::date - (%(period_days)s - 1),
                       (select min((occurred_at at time zone %(tz)s)::date)
                        from analytics.stg_events)
                   ) as first_day)
               insert into analytics.dim_date (
                   date_key, date, year, quarter, month, day, iso_week, weekday,
                   weekday_name, is_weekend)
               select to_char(day, 'YYYYMMDD')::integer, day,
                      extract(year from day), extract(quarter from day),
                      extract(month from day), extract(day from day),
                      extract(week from day), extract(isodow from day),
                      trim(to_char(day, 'Day')), extract(isodow from day) >= 6
               from bounds,
                    generate_series(bounds.first_day, %(today)s::date, interval '1 day')
                        as series(moment),
                    lateral (select moment::date as day) as days
               on conflict (date_key) do nothing""",
            {"today": today, "period_days": period_days, "tz": self._timezone},
        )
        return cursor.rowcount
