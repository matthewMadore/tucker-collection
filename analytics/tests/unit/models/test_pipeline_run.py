"""Tests for tucker_analytics.models.pipeline_run."""

from datetime import UTC, datetime

from tucker_analytics.enums import RunStatus, RunTrigger
from tucker_analytics.models import PipelineRun


def test_a_row_becomes_a_run_with_enum_values() -> None:
    requested = datetime(2026, 12, 20, 12, tzinfo=UTC)

    run = PipelineRun.from_row(
        {
            "id": 7,
            "trigger": "admin",
            "status": "running",
            "requested_at": requested,
            "started_at": None,
        }
    )

    assert run == PipelineRun(7, RunTrigger.ADMIN, RunStatus.RUNNING, requested, None)
