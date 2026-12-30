"""Frozen records passed between the pipeline's steps."""

from dataclasses import dataclass
from datetime import date, datetime, timedelta
from typing import Self

from tucker_analytics.enums import CheckSeverity, RunStatus, RunTrigger
from tucker_analytics.rows import PipelineRunRow
from tucker_analytics.settings import Settings


@dataclass(frozen=True)
class PipelineRun:
    """A run, as recorded in the store's pipeline_runs table."""

    id: int
    trigger: RunTrigger
    status: RunStatus
    requested_at: datetime
    started_at: datetime | None

    @classmethod
    def from_row(cls, row: PipelineRunRow) -> Self:
        """Return the run from its stored columns, with enum values."""
        return cls(
            id=row.id,
            trigger=RunTrigger(row.trigger),
            status=RunStatus(row.status),
            requested_at=row.requested_at,
            started_at=row.started_at,
        )


@dataclass(frozen=True)
class ExtractResult:
    """What one extract copied into staging.

    Attributes:
        watermark_from: The last event id already loaded before this
            run; this run read events after it.
        watermark_to: The last event id this run read (the same as
            watermark_from when there was nothing new).
        events_read: How many events were copied.
    """

    watermark_from: int
    watermark_to: int
    events_read: int


@dataclass(frozen=True)
class HistoryChange:
    """What one update of a type 2 dimension changed.

    Attributes:
        closed: Versions ended (the row changed or was deleted).
        opened: New versions started (new rows, or changed ones).
    """

    closed: int
    opened: int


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


@dataclass(frozen=True)
class CheckContext:
    """What the data-quality checks need to know about the run.

    Attributes:
        run_id: The run being checked (its staged and loaded rows).
        window: The period the marts were built for.
        now: When the run started.
        freshness_days: Warn when the newest event is older than this.
    """

    run_id: int
    window: MartWindow
    now: datetime
    freshness_days: int


@dataclass(frozen=True)
class CheckResult:
    """The outcome of one data-quality check.

    Attributes:
        name: The check's name, recorded on a run it stopped.
        severity: Whether failing stops the run.
        passed: Whether the data met the rule.
        detail: What was found, without personal data.
    """

    name: str
    severity: CheckSeverity
    passed: bool
    detail: str

    @property
    def blocks_publishing(self) -> bool:
        """Return whether this result stops the run."""
        return not self.passed and self.severity is CheckSeverity.ERROR


@dataclass(frozen=True)
class RunSummary:
    """What a finished run did, recorded on its pipeline_runs row.

    Attributes:
        watermark_from: The last event id loaded before the run.
        watermark_to: The last event id the run read; the next run
            starts after it.
        events_read: Events copied into staging.
        events_loaded: Events loaded into the fact table (the rest were
            bots or duplicates).
    """

    watermark_from: int
    watermark_to: int
    events_read: int
    events_loaded: int
