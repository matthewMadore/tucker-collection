"""The Stats page's JSON, typed (the serving contract)."""

from typing import TypedDict


class Totals(TypedDict):
    """The period's totals."""

    visitors: int
    visits: int
    page_views: int
    pages_per_visit: float | None


class DailyEntry(TypedDict):
    """One day."""

    date: str
    page_views: int
    visitors: int


class FunnelEntry(TypedDict):
    """One funnel step."""

    step: str
    visitors: int


class PieceEntry(TypedDict):
    """One piece's numbers."""

    piece_id: int
    name: str
    series: str | None
    views: int
    visitors: int
    photo_opens: int
    asks: int
    messages: int
    sold: bool
    browse_rate: float | None
    ask_rate: float | None


class SeriesEntry(TypedDict):
    """One series' numbers."""

    name: str
    views: int
    visitors: int


class FilterEntry(TypedDict):
    """One Filter menu choice."""

    label: str
    uses: int


class ReferrerEntry(TypedDict):
    """One referring site."""

    source: str
    visits: int


class DeviceEntry(TypedDict):
    """One kind of device."""

    device: str
    visitors: int
    share: float


class CoverEntry(TypedDict):
    """One piece whose cover might change."""

    piece_id: int
    name: str
    position: int
    share: float
    photo_opens: int


class StatsPayload(TypedDict):
    """The whole snapshot (tests/fixtures/stats_snapshot.json)."""

    schema_version: int
    period_days: int
    period_start: str
    period_end: str
    totals: Totals
    orders: int
    daily: list[DailyEntry]
    funnel: list[FunnelEntry]
    pieces: list[PieceEntry]
    series: list[SeriesEntry]
    filters: list[FilterEntry]
    referrers: list[ReferrerEntry]
    devices: list[DeviceEntry]
    cover_candidates: list[CoverEntry]
