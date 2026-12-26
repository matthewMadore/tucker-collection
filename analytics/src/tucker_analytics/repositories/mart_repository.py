"""Reads the live marts, for the Stats page's snapshot."""

from tucker_analytics.database import require_row
from tucker_analytics.types import Connection, Row


class MartRepository:
    """Reads the live (published) marts.

    Each method returns rows ordered and limited the way the Stats page
    shows them.
    """

    def __init__(self, conn: Connection) -> None:
        """Set the connection."""
        self._conn = conn

    def totals(self) -> Row:
        """Return the period's totals (one row)."""
        return require_row(
            self._conn.execute("select * from analytics.mart_site_totals").fetchone()
        )

    def daily(self) -> list[Row]:
        """Return each day of the period, oldest first."""
        return self._rows("select * from analytics.mart_site_daily order by date")

    def funnel(self) -> list[Row]:
        """Return the funnel's steps in order."""
        return self._rows("select step, visitors from analytics.mart_funnel order by step_order")

    def pieces(self, limit: int) -> list[Row]:
        """Return the most viewed pieces."""
        return self._rows(
            "select * from analytics.mart_piece_stats order by views desc, name limit %s", (limit,)
        )

    def series(self) -> list[Row]:
        """Return series, most viewed first."""
        return self._rows("select * from analytics.mart_series_stats order by views desc, name")

    def filters(self) -> list[Row]:
        """Return filter choices, most used first."""
        return self._rows("select * from analytics.mart_filters order by uses desc, label")

    def referrers(self, limit: int) -> list[Row]:
        """Return the sites visits came from, most first."""
        return self._rows(
            "select * from analytics.mart_referrers order by visits desc, source limit %s",
            (limit,),
        )

    def devices(self) -> list[Row]:
        """Return kinds of device, most visitors first."""
        return self._rows(
            "select * from analytics.mart_devices order by visitors desc, device_class"
        )

    def cover_candidates(self) -> list[Row]:
        """Return pieces whose cover might change, strongest first."""
        return self._rows(
            "select * from analytics.mart_cover_candidates order by share desc, piece_id"
        )

    def _rows(self, query: str, params: tuple[object, ...] = ()) -> list[Row]:
        """Return every row of a query."""
        return self._conn.execute(query, params).fetchall()
