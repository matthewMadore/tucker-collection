"""Tests for tucker_analytics.enums."""

from tucker_analytics.enums import CheckSeverity, RunStatus, RunTrigger


def test_there_are_errors_and_warnings() -> None:
    assert [severity.value for severity in CheckSeverity] == ["error", "warning"]


def test_values_match_the_stores_pipeline_run_status() -> None:
    assert [status.value for status in RunStatus] == [
        "requested",
        "running",
        "succeeded",
        "failed",
    ]


def test_values_match_the_stores_pipeline_run_trigger() -> None:
    assert [trigger.value for trigger in RunTrigger] == ["schedule", "admin", "cli"]
