"""The marts: one reporting table per section of the Stats page."""

from tucker_analytics.marts.cover_candidate_mart import CoverCandidateMart
from tucker_analytics.marts.device_mart import DeviceMart
from tucker_analytics.marts.filter_mart import FilterMart
from tucker_analytics.marts.funnel_mart import FunnelMart
from tucker_analytics.marts.mart import Mart
from tucker_analytics.marts.mart_builder import BUILD_PREFIX, MartBuilder
from tucker_analytics.marts.photo_position_mart import PhotoPositionMart
from tucker_analytics.marts.piece_stats_mart import PieceStatsMart
from tucker_analytics.marts.referrer_mart import ReferrerMart
from tucker_analytics.marts.series_stats_mart import SeriesStatsMart
from tucker_analytics.marts.site_daily_mart import SiteDailyMart
from tucker_analytics.marts.site_totals_mart import SiteTotalsMart

ALL_MARTS: tuple[Mart, ...] = (
    SiteTotalsMart(),
    SiteDailyMart(),
    PieceStatsMart(),
    FunnelMart(),
    SeriesStatsMart(),
    FilterMart(),
    ReferrerMart(),
    DeviceMart(),
    PhotoPositionMart(),
    CoverCandidateMart(),
)
"""Every mart, built and published together each run."""

__all__ = [
    "ALL_MARTS",
    "BUILD_PREFIX",
    "CoverCandidateMart",
    "DeviceMart",
    "FilterMart",
    "FunnelMart",
    "Mart",
    "MartBuilder",
    "PhotoPositionMart",
    "PieceStatsMart",
    "ReferrerMart",
    "SeriesStatsMart",
    "SiteDailyMart",
    "SiteTotalsMart",
]
