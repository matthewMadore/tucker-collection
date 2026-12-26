"""Tests for tucker_analytics.models.mart_window."""

from datetime import date

from tucker_analytics.models import MartWindow
from tucker_analytics.settings import Settings


def test_the_window_covers_the_period_ending_today() -> None:
    window = MartWindow.ending(date(2026, 12, 20), Settings(database_url="x", period_days=30))

    assert (window.start, window.end) == (date(2026, 11, 21), date(2026, 12, 20))
    assert window.timezone == "America/Los_Angeles"
    assert (window.min_rate_visitors, window.min_cover_opens) == (30, 30)


def test_the_sql_parameters_include_date_keys() -> None:
    window = MartWindow(date(2026, 12, 14), date(2026, 12, 20), "UTC", 2, 3, 0.4)

    assert window.params() == {
        "start_date": date(2026, 12, 14),
        "end_date": date(2026, 12, 20),
        "start_key": 20261214,
        "end_key": 20261220,
        "tz": "UTC",
        "min_rate_visitors": 2,
        "min_cover_opens": 3,
        "min_cover_share": 0.4,
    }
