"""Fake but realistic visits, for trying the Stats page locally."""

import random
import uuid
from collections.abc import Iterator
from datetime import datetime, timedelta
from typing import Any

from tucker_analytics.sample.catalog import Catalog, SamplePiece
from tucker_analytics.types import Connection

COLUMNS = (
    "event_uuid",
    "event_type",
    "occurred_at",
    "visitor_id",
    "path",
    "art_piece_id",
    "image_id",
    "image_position",
    "filter",
    "referrer_host",
    "device_class",
    "is_bot",
)

DEVICES = (("mobile", 60), ("desktop", 35), ("tablet", 5))
REFERRERS = (
    (None, 45),
    ("www.ebay.com", 25),
    ("www.google.com", 15),
    ("www.instagram.com", 10),
    ("www.facebook.com", 5),
)
BOT_SHARE = 0.05
DOUBLE_FIRE_SHARE = 0.02
RETURN_SHARE = 0.25
FILTER_SHARE = 0.3
ASK_SHARE = 0.05
MESSAGE_SHARE = 0.4

type Event = dict[str, Any]


class SampleEventGenerator:
    """Writes fake visits into the store's events table.

    Shaped like real traffic so every Stats section has something to
    show: mostly phones; some visitors from eBay or Google; a few
    pieces much more popular than the rest (each piece's appeal falls
    off with its rank, like real popularity); photo opens, the
    occasional Ask and message; some returning visitors; and a few bots
    and double-fired events for the pipeline to clean out. A seed makes
    the same events every time.

    Never for the live site: the CLI refuses in production.
    """

    def __init__(self, conn: Connection, seed: int | None = None) -> None:
        """Set the connection and the random seed."""
        self._conn = conn
        self._rng = random.Random(seed)

    def generate(self, visitors: int, days: int, now: datetime) -> int:
        """Write visits from ``visitors`` people over the last ``days``.

        Returns:
            How many events were written.

        Raises:
            LookupError: The gallery has no pieces to visit.
        """
        catalog = Catalog.load(self._conn)
        if not catalog.pieces:
            raise LookupError("the gallery has no published pieces to visit")
        appeal = self._appeal(catalog.pieces)
        start = now - timedelta(days=days)
        events = [
            event
            for _ in range(visitors)
            for event in self._visitor(catalog, appeal, start, now)
            if event["occurred_at"] <= now
        ]
        events.sort(key=lambda event: event["occurred_at"])
        with self._conn.cursor() as cursor:
            with cursor.copy(f"copy public.events ({', '.join(COLUMNS)}) from stdin") as copy:
                for event in events:
                    copy.write_row(tuple(event[column] for column in COLUMNS))
        return len(events)

    def _appeal(self, pieces: tuple[SamplePiece, ...]) -> list[float]:
        """Return how likely each piece is to be opened."""
        ranks = list(range(1, len(pieces) + 1))
        self._rng.shuffle(ranks)
        return [1 / rank**1.1 for rank in ranks]

    def _visitor(
        self, catalog: Catalog, appeal: list[float], start: datetime, now: datetime
    ) -> Iterator[Event]:
        """Yield one person's visits (a bot's, sometimes)."""
        person: Event = {
            "visitor_id": self._uuid(),
            "device_class": self._pick(DEVICES),
            "is_bot": self._rng.random() < BOT_SHARE,
        }
        visits = 1 + (self._rng.randint(1, 3) if self._rng.random() < RETURN_SHARE else 0)
        at = self._moment(start, now)
        for number in range(visits):
            yield from self._visit(catalog, appeal, person, at, first=number == 0)
            at += timedelta(hours=self._rng.uniform(2, 24 * 5))

    def _visit(
        self, catalog: Catalog, appeal: list[float], person: Event, at: datetime, first: bool
    ) -> Iterator[Event]:
        """Yield one visit: the gallery, maybe a filter, then pieces."""
        referrer = self._pick(REFERRERS) if first else None
        yield self._event(person, at, "page_view", "/", referrer_host=referrer)
        if self._rng.random() < FILTER_SHARE:
            at = self._later(at)
            yield self._event(
                person, at, "filter_used", "/", filter=self._rng.choice(catalog.filters)
            )
        opened = self._rng.randint(1, 12 if person["is_bot"] else 4)
        for piece in self._rng.choices(catalog.pieces, weights=appeal, k=opened):
            at = self._later(at)
            path = f"/art/{piece.id}"
            view = self._event(person, at, "page_view", path, art_piece_id=piece.id)
            yield view
            if self._rng.random() < DOUBLE_FIRE_SHARE:
                yield {
                    **view,
                    "event_uuid": self._uuid(),
                    "occurred_at": at + timedelta(seconds=1),
                }
            for position in self._photos_opened(piece):
                at = self._later(at, most=20)
                yield self._event(
                    person,
                    at,
                    "photo_view",
                    path,
                    art_piece_id=piece.id,
                    image_id=piece.image_ids[position],
                    image_position=position,
                )
            if self._rng.random() < ASK_SHARE:
                at = self._later(at)
                yield self._event(person, at, "ask_clicked", path, art_piece_id=piece.id)
                if self._rng.random() < MESSAGE_SHARE:
                    at = self._later(at, most=300)
                    yield self._event(
                        person, at, "contact_sent", "/contact", art_piece_id=piece.id
                    )

    def _photos_opened(self, piece: SamplePiece) -> list[int]:
        """Return the photo positions a visitor opens on a piece."""
        if not piece.image_ids:
            return []
        opens = self._rng.choices((0, 1, 2, 3), weights=(40, 30, 20, 10))[0]
        return [self._rng.randrange(len(piece.image_ids)) for _ in range(opens)]

    def _event(
        self, person: Event, at: datetime, event_type: str, path: str, **fields: Any
    ) -> Event:
        """Return one event row."""
        return {
            "event_uuid": self._uuid(),
            "event_type": event_type,
            "occurred_at": at,
            "path": path,
            "art_piece_id": None,
            "image_id": None,
            "image_position": None,
            "filter": None,
            "referrer_host": None,
            **person,
            **fields,
        }

    def _uuid(self) -> uuid.UUID:
        """Return a random id from the seeded generator (repeatable)."""
        return uuid.UUID(int=self._rng.getrandbits(128), version=4)

    def _moment(self, start: datetime, end: datetime) -> datetime:
        """Return a random moment in the period."""
        return start + (end - start) * self._rng.random()

    def _later(self, at: datetime, most: int = 90) -> datetime:
        """Return a few seconds after ``at`` (the next click)."""
        return at + timedelta(seconds=self._rng.uniform(5, most))

    def _pick(self, options: tuple[tuple[Any, int], ...]) -> Any:
        """Return one option, chosen by weight."""
        values = [value for value, _ in options]
        weights = [weight for _, weight in options]
        return self._rng.choices(values, weights=weights)[0]
