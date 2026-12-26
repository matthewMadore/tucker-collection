"""Tests for tucker_analytics.quality.quality_gate."""

import logging
from typing import ClassVar, cast

import pytest

from tests.helpers import CONTEXT
from tucker_analytics.enums import CheckSeverity
from tucker_analytics.models import CheckContext, CheckResult
from tucker_analytics.quality import Check, QualityGate, QualityGateError
from tucker_analytics.types import Connection

NO_DATABASE = cast(Connection, None)


class Passing(Check):
    """Always passes."""

    name: ClassVar[str] = "passing"

    def run(self, conn: Connection, context: CheckContext) -> CheckResult:
        """Pass."""
        return self.result(True, "fine")


class FailingError(Check):
    """Always fails, as an error."""

    name: ClassVar[str] = "broken"

    def run(self, conn: Connection, context: CheckContext) -> CheckResult:
        """Fail."""
        return self.result(False, "3 missing")


class FailingWarning(Check):
    """Always fails, as a warning."""

    name: ClassVar[str] = "stale"
    severity: ClassVar[CheckSeverity] = CheckSeverity.WARNING

    def run(self, conn: Connection, context: CheckContext) -> CheckResult:
        """Fail softly."""
        return self.result(False, "old")


def test_passing_checks_and_warnings_let_the_run_publish(caplog: pytest.LogCaptureFixture) -> None:
    caplog.set_level(logging.INFO)

    results = QualityGate([Passing(), FailingWarning()]).evaluate(NO_DATABASE, CONTEXT)

    assert [result.name for result in results] == ["passing", "stale"]
    assert "check stale failed (warning): old" in caplog.text


def test_a_failed_error_stops_the_run_after_every_check_ran() -> None:
    with pytest.raises(QualityGateError, match="broken: 3 missing") as raised:
        QualityGate([FailingWarning(), FailingError(), Passing()]).evaluate(NO_DATABASE, CONTEXT)

    assert raised.value.failed.name == "broken"
    assert [result.name for result in raised.value.results] == ["stale", "broken", "passing"]
