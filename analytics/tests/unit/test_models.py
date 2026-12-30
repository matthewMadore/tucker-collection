"""Tests for tucker_analytics.models."""

import dataclasses
from datetime import UTC, date, datetime

import pytest

from tucker_analytics.enums import CheckSeverity, RunStatus, RunTrigger
from tucker_analytics.models import CheckResult, HistoryChange, MartWindow, PipelineRun
from tucker_analytics.rows import PipelineRunRow
from tucker_analytics.settings import Settings


@pytest.mark.parametrize(
    ("severity", "passed", "blocks"),
    [
        (CheckSeverity.ERROR, False, True),
        (CheckSeverity.ERROR, True, False),
        (CheckSeverity.WARNING, False, False),
        (CheckSeverity.WARNING, True, False),
    ],
)
def test_only_a_failed_error_blocks_publishing(
    severity: CheckSeverity, passed: bool, blocks: bool
) -> None:
    assert CheckResult("rows", severity, passed, "detail").blocks_publishing is blocks


def test_a_change_is_a_frozen_pair_of_counts() -> None:
    change = HistoryChange(closed=1, opened=2)

    assert (change.closed, change.opened) == (1, 2)
    with pytest.raises(dataclasses.FrozenInstanceError):
        change.opened = 3  # type: ignore[misc]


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


def test_a_row_becomes_a_run_with_enum_values() -> None:
    requested = datetime(2026, 12, 20, 12, tzinfo=UTC)

    run = PipelineRun.from_row(PipelineRunRow(7, "admin", "running", requested, None))

    assert run == PipelineRun(7, RunTrigger.ADMIN, RunStatus.RUNNING, requested, None)
