"""Settings, read from the environment."""

import os
from collections.abc import Mapping
from dataclasses import dataclass
from typing import Self
from zoneinfo import ZoneInfo, ZoneInfoNotFoundError


@dataclass(frozen=True)
class Settings:
    """How the pipeline connects and what its numbers mean.

    Only the connection, the environment, the time zone and the polling
    interval come from the environment. The rest are fixed definitions
    from docs/metrics.md, kept here so every step and test agrees.

    Attributes:
        database_url: The store's Postgres, as a libpq URL.
        environment: "production" refuses fake sample events.
        timezone: Days in the Stats page start at midnight here.
        poll_seconds: How long the worker waits for a NOTIFY before
            checking for requested runs anyway.
        period_days: The Stats page's totals cover this many days.
        session_gap_minutes: A visit ends after this long idle.
        duplicate_seconds: The same event again within this is a
            double-fire, not a new event.
        min_rate_visitors: A rate is shown only with at least this many
            visitors behind it.
        min_cover_opens: Photo-position hints need this many opens.
        min_cover_share: ...and one photo with at least this share.
        stale_run_minutes: A run still "running" after this long was
            interrupted (the worker stopped mid-run).
        freshness_days: Warn when the newest event is older than this.
        snapshots_kept: Older Stats snapshots are deleted.
    """

    database_url: str
    environment: str = "local"
    timezone: str = "America/Los_Angeles"
    poll_seconds: float = 60.0
    period_days: int = 30
    session_gap_minutes: int = 30
    duplicate_seconds: int = 2
    min_rate_visitors: int = 30
    min_cover_opens: int = 30
    min_cover_share: float = 0.4
    stale_run_minutes: int = 30
    freshness_days: int = 2
    snapshots_kept: int = 168

    def __post_init__(self) -> None:
        """Reject settings that can't work.

        Raises:
            ValueError: The URL is empty, the time zone is unknown, or
                the polling interval isn't positive.
        """
        if not self.database_url:
            raise ValueError("DATABASE_URL is required")
        try:
            ZoneInfo(self.timezone)
        except ZoneInfoNotFoundError as error:
            raise ValueError(f"unknown time zone: {self.timezone}") from error
        if self.poll_seconds <= 0:
            raise ValueError("ANALYTICS_POLL_SECONDS must be positive")

    @classmethod
    def from_env(cls, environ: Mapping[str, str] = os.environ) -> Self:
        """Return the settings from environment variables.

        Args:
            environ: The variables; the process environment by default.

        Returns:
            The settings, with defaults for whatever isn't set.
        """
        defaults = cls(database_url="unset")
        return cls(
            database_url=environ.get("DATABASE_URL", ""),
            environment=environ.get("ANALYTICS_ENV", defaults.environment),
            timezone=environ.get("ANALYTICS_TIMEZONE", defaults.timezone),
            poll_seconds=float(environ.get("ANALYTICS_POLL_SECONDS", str(defaults.poll_seconds))),
        )

    @property
    def is_production(self) -> bool:
        """Return whether this is the live site."""
        return self.environment == "production"
