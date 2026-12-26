"""What the data-quality checks need to know about the run."""

from dataclasses import dataclass
from datetime import datetime

from tucker_analytics.models.mart_window import MartWindow


@dataclass(frozen=True)
class CheckContext:
    """What the data-quality checks need to know about the run.

    Attributes:
        run_id: The run being checked (its staged and loaded rows).
        window: The period the marts were built for.
        now: When the run started.
        freshness_days: Warn when the newest event is older than this.
    """

    run_id: int
    window: MartWindow
    now: datetime
    freshness_days: int
