"""Tests for tucker_analytics.enums.run_trigger."""

from tucker_analytics.enums import RunTrigger


def test_values_match_the_stores_pipeline_run_trigger() -> None:
    assert [trigger.value for trigger in RunTrigger] == ["schedule", "admin", "cli"]
