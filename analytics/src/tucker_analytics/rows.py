"""Typed shapes of query results (database.fetch_one/fetch_all).

Each dataclass names exactly the columns its query selects (psycopg's
class_row passes them by name), so every value read from the database
has a real type instead of being looked up in a dictionary.
"""

from dataclasses import dataclass
from datetime import date, datetime
from decimal import Decimal


@dataclass(frozen=True)
class Count:
    """A ``select count(*) as n`` result."""

    n: int


@dataclass(frozen=True)
class NewestEvent:
    """When the newest loaded event happened, if there is one."""

    newest: datetime | None


@dataclass(frozen=True)
class SchemaVersion:
    """An unsupported events schema version, if any event uses one."""

    v: int | None


@dataclass(frozen=True)
class StagedRange:
    """How many events were staged, and the last one's id."""

    events_read: int
    watermark_to: int


@dataclass(frozen=True)
class Watermark:
    """The last event id a successful run loaded."""

    watermark: int


@dataclass(frozen=True)
class InsertedId:
    """The id of a row just inserted (``returning id``)."""

    id: int


@dataclass(frozen=True)
class MigrationName:
    """An applied migration's file name."""

    name: str


@dataclass(frozen=True)
class PipelineRunRow:
    """A claimed run's columns, as stored (enums as their text)."""

    id: int
    trigger: str
    status: str
    requested_at: datetime
    started_at: datetime | None


@dataclass(frozen=True)
class RunRecord:
    """A run with its outcome, for the status command."""

    id: int
    trigger: str
    status: str
    requested_at: datetime
    finished_at: datetime | None
    events_read: int | None
    events_loaded: int | None
    failed_check: str | None
    error: str | None


@dataclass(frozen=True)
class SiteTotals:
    """mart_site_totals: the period's totals (one row)."""

    period_start: date
    period_end: date
    visitors: int
    visits: int
    page_views: int
    pages_per_visit: Decimal | None
    orders: int


@dataclass(frozen=True)
class DailyTotals:
    """A row of mart_site_daily."""

    date: date
    page_views: int
    visitors: int


@dataclass(frozen=True)
class FunnelStep:
    """A row of mart_funnel."""

    step: str
    visitors: int


@dataclass(frozen=True)
class PieceStats:
    """A row of mart_piece_stats."""

    piece_id: int
    name: str
    series_name: str | None
    views: int
    visitors: int
    photo_opens: int
    asks: int
    messages: int
    sold: bool
    browse_rate: Decimal | None
    ask_rate: Decimal | None


@dataclass(frozen=True)
class SeriesStats:
    """A row of mart_series_stats."""

    name: str
    views: int
    visitors: int


@dataclass(frozen=True)
class FilterUses:
    """A row of mart_filters."""

    label: str
    uses: int


@dataclass(frozen=True)
class ReferrerVisits:
    """A row of mart_referrers."""

    source: str
    visits: int


@dataclass(frozen=True)
class DeviceShare:
    """A row of mart_devices."""

    device_class: str
    visitors: int
    share: Decimal


@dataclass(frozen=True)
class CoverCandidate:
    """A row of mart_cover_candidates."""

    piece_id: int
    name: str
    image_position: int
    share: Decimal
    photo_opens: int


@dataclass(frozen=True)
class SamplePieceRow:
    """A gallery piece and its photo ids, for the sample generator."""

    id: int
    image_ids: list[int]


@dataclass(frozen=True)
class Slug:
    """A series' or character's slug."""

    slug: str
