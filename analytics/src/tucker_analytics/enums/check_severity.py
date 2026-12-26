"""How serious a failed data-quality check is."""

from enum import StrEnum


class CheckSeverity(StrEnum):
    """How serious a failed data-quality check is.

    A failed ERROR check stops the run: nothing is published and the
    Stats page keeps its last good numbers. A failed WARNING is logged
    and the run publishes anyway.
    """

    ERROR = "error"
    WARNING = "warning"
