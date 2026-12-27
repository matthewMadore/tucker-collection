"""Turns the live marts into the Stats page's JSON."""

from datetime import date
from decimal import Decimal

from tucker_analytics.repositories import MartRepository
from tucker_analytics.stats_payload import StatsPayload

SCHEMA_VERSION = 1
TOP_PIECES = 20
TOP_REFERRERS = 10


def number(value: Decimal | None) -> float | None:
    """Return a rate or share as a JSON number."""
    return None if value is None else float(value)


def iso(day: date) -> str:
    """Return a date as YYYY-MM-DD."""
    return day.isoformat()


class SnapshotBuilder:
    """Turns the live marts into the JSON the Stats page shows.

    This JSON is the serving contract with the store (StatsPayload; the
    store's type check reads the same example, tests/fixtures/
    stats_snapshot.json), so the store never reads the pipeline's own
    tables. Decimals become numbers and dates become ISO strings.
    """

    def __init__(self, marts: MartRepository) -> None:
        """Set where to read the marts."""
        self._marts = marts

    def build(self) -> StatsPayload:
        """Return the snapshot payload."""
        totals = self._marts.totals()
        return {
            "schema_version": SCHEMA_VERSION,
            "period_days": (totals.period_end - totals.period_start).days + 1,
            "period_start": iso(totals.period_start),
            "period_end": iso(totals.period_end),
            "totals": {
                "visitors": totals.visitors,
                "visits": totals.visits,
                "page_views": totals.page_views,
                "pages_per_visit": number(totals.pages_per_visit),
            },
            "orders": totals.orders,
            "daily": [
                {"date": iso(day.date), "page_views": day.page_views, "visitors": day.visitors}
                for day in self._marts.daily()
            ],
            "funnel": [
                {"step": step.step, "visitors": step.visitors} for step in self._marts.funnel()
            ],
            "pieces": [
                {
                    "piece_id": piece.piece_id,
                    "name": piece.name,
                    "series": piece.series_name,
                    "views": piece.views,
                    "visitors": piece.visitors,
                    "photo_opens": piece.photo_opens,
                    "asks": piece.asks,
                    "messages": piece.messages,
                    "sold": piece.sold,
                    "browse_rate": number(piece.browse_rate),
                    "ask_rate": number(piece.ask_rate),
                }
                for piece in self._marts.pieces(TOP_PIECES)
            ],
            "series": [
                {"name": series.name, "views": series.views, "visitors": series.visitors}
                for series in self._marts.series()
            ],
            "filters": [
                {"label": choice.label, "uses": choice.uses} for choice in self._marts.filters()
            ],
            "referrers": [
                {"source": site.source, "visits": site.visits}
                for site in self._marts.referrers(TOP_REFERRERS)
            ],
            "devices": [
                {
                    "device": device.device_class,
                    "visitors": device.visitors,
                    "share": float(device.share),
                }
                for device in self._marts.devices()
            ],
            "cover_candidates": [
                {
                    "piece_id": candidate.piece_id,
                    "name": candidate.name,
                    "position": candidate.image_position,
                    "share": float(candidate.share),
                    "photo_opens": candidate.photo_opens,
                }
                for candidate in self._marts.cover_candidates()
            ],
        }
