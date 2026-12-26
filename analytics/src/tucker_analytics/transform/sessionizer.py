"""Groups each visitor's events into visits."""

from tucker_analytics.database import require_row
from tucker_analytics.types import Connection


class Sessionizer:
    """Groups each visitor's events into visits (sessions).

    A visit ends after a gap of more than ``gap_minutes`` without
    activity. Visits are numbered per visitor: 1, 2, 3...

    Visits can span runs (a visitor browsing at 2:55 and 3:05), so
    analytics.visitor_sessions remembers each visitor's last event and
    visit number; a run's first event for a visitor continues that visit
    if it's close enough.

    The numbering is two window functions over each visitor's kept
    events, in time order: ``lag()`` finds the gap since the previous
    event, and a running ``sum()`` of "this starts a visit" flags gives
    the visit number.
    """

    def __init__(self, conn: Connection, gap_minutes: int) -> None:
        """Set the connection and how long a pause ends a visit."""
        self._conn = conn
        self._gap_minutes = gap_minutes

    def apply(self) -> int:
        """Number the visits of the staged events.

        Returns:
            How many new visits started in this run.
        """
        self._number_visits()
        started = self._count_new_visits()
        self._remember_last_visits()
        return started

    def _number_visits(self) -> None:
        """Set session_number on every kept staged event."""
        self._conn.execute(
            """with timeline as (
                   select event_id, visitor_id, occurred_at,
                          lag(occurred_at) over (
                              partition by visitor_id order by occurred_at, event_id
                          ) as previous_at
                   from analytics.stg_events
                   where excluded_reason is null),
               flagged as (
                   select t.event_id, t.visitor_id, t.occurred_at,
                          coalesce(v.session_number, 0) as before,
                          case when coalesce(t.previous_at, v.last_occurred_at) is null
                                 or t.occurred_at - coalesce(t.previous_at, v.last_occurred_at)
                                    > make_interval(mins => %s)
                               then 1 else 0 end as starts_visit
                   from timeline t
                   left join analytics.visitor_sessions v using (visitor_id)),
               numbered as (
                   select event_id,
                          before + sum(starts_visit) over (
                              partition by visitor_id order by occurred_at, event_id
                          ) as session_number
                   from flagged)
               update analytics.stg_events s set session_number = numbered.session_number
               from numbered
               where s.event_id = numbered.event_id""",
            (self._gap_minutes,),
        )

    def _count_new_visits(self) -> int:
        """Return how many staged visits are new, not continued."""
        row = require_row(
            self._conn.execute(
                """select count(*) as started from (
                       select distinct s.visitor_id, s.session_number
                       from analytics.stg_events s
                       left join analytics.visitor_sessions v using (visitor_id)
                       where s.excluded_reason is null
                         and s.session_number is distinct from v.session_number
                   ) as visits"""
            ).fetchone()
        )
        started: int = row["started"]
        return started

    def _remember_last_visits(self) -> None:
        """Save each visitor's last event and visit for the next run."""
        self._conn.execute(
            """insert into analytics.visitor_sessions as v
                   (visitor_id, last_occurred_at, session_number)
               select distinct on (visitor_id) visitor_id, occurred_at, session_number
               from analytics.stg_events
               where excluded_reason is null
               order by visitor_id, occurred_at desc, event_id desc
               on conflict (visitor_id) do update
                   set last_occurred_at = excluded.last_occurred_at,
                       session_number = excluded.session_number"""
        )
