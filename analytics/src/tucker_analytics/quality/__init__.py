"""The audit step: data-quality checks, and the gate applying them."""

from tucker_analytics.quality.check import Check
from tucker_analytics.quality.current_version_check import CurrentVersionCheck
from tucker_analytics.quality.freshness_check import FreshnessCheck
from tucker_analytics.quality.key_check import KeyCheck
from tucker_analytics.quality.mart_totals_check import MartTotalsCheck
from tucker_analytics.quality.null_check import NullCheck
from tucker_analytics.quality.quality_gate import QualityGate
from tucker_analytics.quality.quality_gate_error import QualityGateError
from tucker_analytics.quality.row_count_check import RowCountCheck

ALL_CHECKS: tuple[Check, ...] = (
    RowCountCheck(),
    NullCheck(),
    KeyCheck(),
    CurrentVersionCheck(),
    MartTotalsCheck(),
    FreshnessCheck(),
)
"""Every check, run on every run before publishing."""

__all__ = [
    "ALL_CHECKS",
    "Check",
    "CurrentVersionCheck",
    "FreshnessCheck",
    "KeyCheck",
    "MartTotalsCheck",
    "NullCheck",
    "QualityGate",
    "QualityGateError",
    "RowCountCheck",
]
