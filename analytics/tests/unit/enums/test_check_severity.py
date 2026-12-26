"""Tests for tucker_analytics.enums.check_severity."""

from tucker_analytics.enums import CheckSeverity


def test_there_are_errors_and_warnings() -> None:
    assert [severity.value for severity in CheckSeverity] == ["error", "warning"]
