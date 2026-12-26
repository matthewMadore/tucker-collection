"""What one extract copied into staging."""

from dataclasses import dataclass


@dataclass(frozen=True)
class ExtractResult:
    """What one extract copied into staging.

    Attributes:
        watermark_from: The last event id already loaded before this
            run; this run read events after it.
        watermark_to: The last event id this run read (the same as
            watermark_from when there was nothing new).
        events_read: How many events were copied.
    """

    watermark_from: int
    watermark_to: int
    events_read: int
