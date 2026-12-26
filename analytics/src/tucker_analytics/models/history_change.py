"""What one update of a type 2 dimension changed."""

from dataclasses import dataclass


@dataclass(frozen=True)
class HistoryChange:
    """What one update of a type 2 dimension changed.

    Attributes:
        closed: Versions ended (the row changed or was deleted).
        opened: New versions started (new rows, or changed ones).
    """

    closed: int
    opened: int
