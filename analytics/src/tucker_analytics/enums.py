"""Fixed sets of values, matching the store's enums where shared."""

from enum import StrEnum


class CheckSeverity(StrEnum):
    """How serious a failed data-quality check is.

    A failed ERROR check stops the run: nothing is published and the
    Stats page keeps its last good numbers. A failed WARNING is logged
    and the run publishes anyway.
    """

    ERROR = "error"
    WARNING = "warning"


class RunStatus(StrEnum):
    """Where a pipeline run is (the store's PipelineRunStatus).

    The store creates runs as requested; the worker claims one (running)
    and finishes it (succeeded or failed).
    """

    REQUESTED = "requested"
    RUNNING = "running"
    SUCCEEDED = "succeeded"
    FAILED = "failed"


class RunTrigger(StrEnum):
    """What asked for a run (the store's PipelineRunTrigger)."""

    SCHEDULE = "schedule"
    ADMIN = "admin"
    CLI = "cli"
