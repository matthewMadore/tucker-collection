"""Tests for tucker_analytics.settings."""

import dataclasses

import pytest

from tucker_analytics.settings import Settings


def test_defaults_come_from_the_metric_definitions() -> None:
    settings = Settings.from_env({"DATABASE_URL": "postgresql://db/store"})

    assert settings.database_url == "postgresql://db/store"
    assert settings.environment == "local"
    assert settings.timezone == "America/Los_Angeles"
    assert settings.poll_seconds == 60.0
    assert settings.period_days == 30
    assert settings.session_gap_minutes == 30
    assert settings.min_rate_visitors == 30
    assert not settings.is_production


def test_the_environment_can_override_connection_zone_and_polling() -> None:
    settings = Settings.from_env(
        {
            "DATABASE_URL": "postgresql://db/store",
            "ANALYTICS_ENV": "production",
            "ANALYTICS_TIMEZONE": "UTC",
            "ANALYTICS_POLL_SECONDS": "5",
        }
    )

    assert settings.is_production
    assert settings.timezone == "UTC"
    assert settings.poll_seconds == 5.0


@pytest.mark.parametrize(
    ("environ", "message"),
    [
        ({}, "DATABASE_URL is required"),
        ({"DATABASE_URL": "x", "ANALYTICS_TIMEZONE": "Mars/Base"}, "unknown time zone"),
        ({"DATABASE_URL": "x", "ANALYTICS_POLL_SECONDS": "0"}, "must be positive"),
    ],
)
def test_settings_that_cannot_work_are_rejected(environ: dict[str, str], message: str) -> None:
    with pytest.raises(ValueError, match=message):
        Settings.from_env(environ)


def test_settings_cannot_change_after_they_are_read() -> None:
    settings = Settings(database_url="x")

    with pytest.raises(dataclasses.FrozenInstanceError):
        settings.period_days = 7  # type: ignore[misc]
