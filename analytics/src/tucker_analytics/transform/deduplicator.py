"""Marks double-fired events."""

from tucker_analytics.types import Connection


class Deduplicator:
    """Marks double-fired events so each click counts once.

    A double-fire is the same event (type, piece, photo and filter) from
    the same visitor within a couple of seconds of the previous one: a
    double click, or a page that sent its beacon twice. Retried beacons
    are already stored once by the store (unique event_uuid); this
    catches the rest.

    It compares events within one run's staging. A double-fire split
    across two runs (seconds apart, exactly at the top of the hour) is
    rare enough to accept.
    """

    def __init__(self, conn: Connection, window_seconds: int) -> None:
        """Set the connection and how close counts as the same event."""
        self._conn = conn
        self._window_seconds = window_seconds

    def apply(self) -> int:
        """Mark double-fires and return how many there were."""
        cursor = self._conn.execute(
            """with gaps as (
                   select event_id,
                          occurred_at - lag(occurred_at) over (
                              partition by visitor_id, event_type, art_piece_id, image_id, filter
                              order by occurred_at, event_id) as since_previous
                   from analytics.stg_events
                   where excluded_reason is null)
               update analytics.stg_events s set excluded_reason = 'duplicate'
               from gaps
               where s.event_id = gaps.event_id
                 and gaps.since_previous <= make_interval(secs => %s)""",
            (self._window_seconds,),
        )
        return cursor.rowcount
