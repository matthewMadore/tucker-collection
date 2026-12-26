"""Where a pipeline run is."""

from enum import StrEnum


class RunStatus(StrEnum):
    """Where a pipeline run is (the store's PipelineRunStatus).

    The store creates runs as requested; the worker claims one (running)
    and finishes it (succeeded or failed).
    """

    REQUESTED = "requested"
    RUNNING = "running"
    SUCCEEDED = "succeeded"
    FAILED = "failed"
