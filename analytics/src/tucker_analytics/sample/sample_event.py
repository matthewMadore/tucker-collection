"""One fake event, a row for the store's events table."""

import uuid
from dataclasses import astuple, dataclass, fields
from datetime import datetime


@dataclass(frozen=True)
class SampleVisitor:
    """Who a fake visit belongs to."""

    visitor_id: uuid.UUID
    device_class: str
    is_bot: bool


@dataclass(frozen=True)
class SampleEvent:
    """One fake event, field for field the events table's columns.

    The piece, photo, filter and referrer only apply to some event
    types, so they're empty unless given (as in the real table).
    """

    event_uuid: uuid.UUID
    event_type: str
    occurred_at: datetime
    visitor_id: uuid.UUID
    path: str
    device_class: str
    is_bot: bool
    art_piece_id: int | None = None
    image_id: int | None = None
    image_position: int | None = None
    filter: str | None = None
    referrer_host: str | None = None

    @classmethod
    def columns(cls) -> tuple[str, ...]:
        """Return the events table's column names, in field order."""
        return tuple(field.name for field in fields(cls))

    def values(self) -> tuple[object, ...]:
        """Return the values, in the same order as columns()."""
        return astuple(self)
