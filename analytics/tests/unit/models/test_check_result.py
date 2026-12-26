"""Tests for tucker_analytics.models.check_result."""

import pytest

from tucker_analytics.enums import CheckSeverity
from tucker_analytics.models import CheckResult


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
