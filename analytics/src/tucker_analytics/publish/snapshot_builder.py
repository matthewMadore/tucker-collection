"""Turns the live marts into the Stats page's JSON."""

from datetime import date
from decimal import Decimal
from typing import Any

from tucker_analytics.repositories import MartRepository

SCHEMA_VERSION = 1
TOP_PIECES = 20
TOP_REFERRERS = 10


def number(value: Decimal | None) -> float | None:
    """Return a rate or share as a JSON number."""
    return None if value is None else float(value)


class SnapshotBuilder:
    """Turns the live marts into the JSON the Stats page shows.

    This JSON is the serving contract with the store (its shape is the
    ``Stats`` type in the store's pages/gallery/Stats.vue), so the
    store never reads the pipeline's own tables. Decimals become
    numbers and dates become ISO strings.
    """

    def __init__(self, marts: MartRepository) -> None:
        """Set where to read the marts."""
        self._marts = marts

    def build(self) -> dict[str, Any]:
        """Return the snapshot payload."""
        totals = self._marts.totals()
        return {
            "schema_version": SCHEMA_VERSION,
            "period_days": (totals["period_end"] - totals["period_start"]).days + 1,
            "period_start": iso(totals["period_start"]),
            "period_end": iso(totals["period_end"]),
            "totals": {
                "visitors": totals["visitors"],
                "visits": totals["visits"],
                "page_views": totals["page_views"],
                "pages_per_visit": number(totals["pages_per_visit"]),
            },
            "orders": totals["orders"],
            "daily": [
                {
                    "date": iso(row["date"]),
                    "page_views": row["page_views"],
                    "visitors": row["visitors"],
                }
                for row in self._marts.daily()
            ],
            "funnel": [
                {"step": row["step"], "visitors": row["visitors"]} for row in self._marts.funnel()
            ],
            "pieces": [
                {
                    "piece_id": row["piece_id"],
                    "name": row["name"],
                    "series": row["series_name"],
                    "views": row["views"],
                    "visitors": row["visitors"],
                    "photo_opens": row["photo_opens"],
                    "asks": row["asks"],
                    "messages": row["messages"],
                    "sold": row["sold"],
                    "browse_rate": number(row["browse_rate"]),
                    "ask_rate": number(row["ask_rate"]),
                }
                for row in self._marts.pieces(TOP_PIECES)
            ],
            "series": [
                {"name": row["name"], "views": row["views"], "visitors": row["visitors"]}
                for row in self._marts.series()
            ],
            "filters": [
                {"label": row["label"], "uses": row["uses"]} for row in self._marts.filters()
            ],
            "referrers": [
                {"source": row["source"], "visits": row["visits"]}
                for row in self._marts.referrers(TOP_REFERRERS)
            ],
            "devices": [
                {
                    "device": row["device_class"],
                    "visitors": row["visitors"],
                    "share": number(row["share"]),
                }
                for row in self._marts.devices()
            ],
            "cover_candidates": [
                {
                    "piece_id": row["piece_id"],
                    "name": row["name"],
                    "position": row["image_position"],
                    "share": number(row["share"]),
                    "photo_opens": row["photo_opens"],
                }
                for row in self._marts.cover_candidates()
            ],
        }


def iso(day: date) -> str:
    """Return a date as YYYY-MM-DD."""
    return day.isoformat()
