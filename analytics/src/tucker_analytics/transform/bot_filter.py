"""Marks staged events from crawlers."""

from tucker_analytics.types import Connection


class BotFilter:
    """Marks staged events from crawlers so they aren't counted.

    The store flags bots when an event arrives (by user agent); they're
    kept in staging, marked, so the row count check can account for
    every event read.
    """

    def __init__(self, conn: Connection) -> None:
        """Set the connection."""
        self._conn = conn

    def apply(self) -> int:
        """Mark bot events and return how many there were."""
        cursor = self._conn.execute(
            """update analytics.stg_events set excluded_reason = 'bot'
               where is_bot and excluded_reason is null"""
        )
        return cursor.rowcount
