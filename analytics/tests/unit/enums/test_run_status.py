"""Tests for tucker_analytics.enums.run_status."""

from tucker_analytics.enums import RunStatus


def test_values_match_the_stores_pipeline_run_status() -> None:
    assert [status.value for status in RunStatus] == [
        "requested",
        "running",
        "succeeded",
        "failed",
    ]
