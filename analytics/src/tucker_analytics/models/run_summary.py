"""What a finished run did, recorded on its pipeline_runs row."""

from dataclasses import dataclass


@dataclass(frozen=True)
class RunSummary:
    """What a finished run did, recorded on its pipeline_runs row.

    Attributes:
        watermark_from: The last event id loaded before the run.
        watermark_to: The last event id the run read; the next run
            starts after it.
        events_read: Events copied into staging.
        events_loaded: Events loaded into the fact table (the rest were
            bots or duplicates).
    """

    watermark_from: int
    watermark_to: int
    events_read: int
    events_loaded: int
