"""Reads the live marts, for the Stats page's snapshot."""

from tucker_analytics.database import fetch_all, fetch_one
from tucker_analytics.rows import (
    CoverCandidate,
    DailyTotals,
    DeviceShare,
    FilterUses,
    FunnelStep,
    PieceStats,
    ReferrerVisits,
    SeriesStats,
    SiteTotals,
)
from tucker_analytics.types import Connection


class MartRepository:
    """Reads the live (published) marts.

    Each method returns typed rows, ordered and limited the way the
    Stats page shows them.
    """

    def __init__(self, conn: Connection) -> None:
        """Set the connection."""
        self._conn = conn

    def totals(self) -> SiteTotals:
        """Return the period's totals (one row)."""
        return fetch_one(
            self._conn,
            SiteTotals,
            """select period_start, period_end, visitors, visits, page_views,
                      pages_per_visit, orders
               from analytics.mart_site_totals""",
        )

    def daily(self) -> list[DailyTotals]:
        """Return each day of the period, oldest first."""
        return fetch_all(
            self._conn,
            DailyTotals,
            "select date, page_views, visitors from analytics.mart_site_daily order by date",
        )

    def funnel(self) -> list[FunnelStep]:
        """Return the funnel's steps in order."""
        return fetch_all(
            self._conn,
            FunnelStep,
            "select step, visitors from analytics.mart_funnel order by step_order",
        )

    def pieces(self, limit: int) -> list[PieceStats]:
        """Return the most viewed pieces."""
        return fetch_all(
            self._conn,
            PieceStats,
            """select piece_id, name, series_name, views, visitors, photo_opens, asks,
                      messages, sold, browse_rate, ask_rate
               from analytics.mart_piece_stats order by views desc, name limit %s""",
            (limit,),
        )

    def series(self) -> list[SeriesStats]:
        """Return series, most viewed first."""
        return fetch_all(
            self._conn,
            SeriesStats,
            """select name, views, visitors from analytics.mart_series_stats
               order by views desc, name""",
        )

    def filters(self) -> list[FilterUses]:
        """Return filter choices, most used first."""
        return fetch_all(
            self._conn,
            FilterUses,
            "select label, uses from analytics.mart_filters order by uses desc, label",
        )

    def referrers(self, limit: int) -> list[ReferrerVisits]:
        """Return the sites visits came from, most first."""
        return fetch_all(
            self._conn,
            ReferrerVisits,
            """select source, visits from analytics.mart_referrers
               order by visits desc, source limit %s""",
            (limit,),
        )

    def devices(self) -> list[DeviceShare]:
        """Return kinds of device, most visitors first."""
        return fetch_all(
            self._conn,
            DeviceShare,
            """select device_class, visitors, share from analytics.mart_devices
               order by visitors desc, device_class""",
        )

    def cover_candidates(self) -> list[CoverCandidate]:
        """Return pieces whose cover might change, strongest first."""
        return fetch_all(
            self._conn,
            CoverCandidate,
            """select piece_id, name, image_position, share, photo_opens
               from analytics.mart_cover_candidates order by share desc, piece_id""",
        )
