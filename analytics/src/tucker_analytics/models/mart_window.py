"""The period and thresholds the marts are built for."""

from dataclasses import dataclass
from datetime import date, timedelta
from typing import Self

from tucker_analytics.settings import Settings


@dataclass(frozen=True)
class MartWindow:
    """The period and thresholds the marts are built for.

    Attributes:
        start: The first day of the period, in the store's time zone.
        end: The last day (today).
        timezone: The store's time zone.
        min_rate_visitors: Rates need this many visitors behind them.
        min_cover_opens: Photo-position hints need this many opens.
        min_cover_share: ...and one photo with at least this share.
    """

    start: date
    end: date
    timezone: str
    min_rate_visitors: int
    min_cover_opens: int
    min_cover_share: float

    @classmethod
    def ending(cls, today: date, settings: Settings) -> Self:
        """Return the Stats page's period, ending today."""
        return cls(
            start=today - timedelta(days=settings.period_days - 1),
            end=today,
            timezone=settings.timezone,
            min_rate_visitors=settings.min_rate_visitors,
            min_cover_opens=settings.min_cover_opens,
            min_cover_share=settings.min_cover_share,
        )

    def params(self) -> dict[str, date | int | float | str]:
        """Return the values the marts' SQL refers to by name."""
        return {
            "start_date": self.start,
            "end_date": self.end,
            "start_key": int(self.start.strftime("%Y%m%d")),
            "end_key": int(self.end.strftime("%Y%m%d")),
            "tz": self.timezone,
            "min_rate_visitors": self.min_rate_visitors,
            "min_cover_opens": self.min_cover_opens,
            "min_cover_share": self.min_cover_share,
        }
