"""A pipeline run, as recorded in the store's pipeline_runs table."""

from dataclasses import dataclass
from datetime import datetime
from typing import Self

from tucker_analytics.enums import RunStatus, RunTrigger
from tucker_analytics.rows import PipelineRunRow


@dataclass(frozen=True)
class PipelineRun:
    """A run, as recorded in the store's pipeline_runs table."""

    id: int
    trigger: RunTrigger
    status: RunStatus
    requested_at: datetime
    started_at: datetime | None

    @classmethod
    def from_row(cls, row: PipelineRunRow) -> Self:
        """Return the run from its stored columns, with enum values."""
        return cls(
            id=row.id,
            trigger=RunTrigger(row.trigger),
            status=RunStatus(row.status),
            requested_at=row.requested_at,
            started_at=row.started_at,
        )
