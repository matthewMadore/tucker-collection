"""What asked for a pipeline run."""

from enum import StrEnum


class RunTrigger(StrEnum):
    """What asked for a run (the store's PipelineRunTrigger)."""

    SCHEDULE = "schedule"
    ADMIN = "admin"
    CLI = "cli"
