"""Copies new events from the store into staging."""

from tucker_analytics.database import fetch_one
from tucker_analytics.extract.unsupported_schema_error import UnsupportedSchemaError
from tucker_analytics.models import ExtractResult
from tucker_analytics.rows import SchemaVersion, StagedRange
from tucker_analytics.types import Connection

SUPPORTED_SCHEMA_VERSION = 1


class EventExtractor:
    """Copies new events from the store into staging.

    Incremental: only events after the watermark (the last event id a
    successful run loaded) are read, so each run reads each event once
    and a run can be repeated safely. Staging holds only this run's
    events; it's replaced every run.
    """

    def __init__(self, conn: Connection) -> None:
        """Set the connection."""
        self._conn = conn

    def extract(self, run_id: int, after: int) -> ExtractResult:
        """Replace staging with the events after ``after``.

        Args:
            run_id: The run, recorded on each staged row.
            after: The watermark: the last event id already loaded.

        Returns:
            How many events were copied, and the new watermark.

        Raises:
            UnsupportedSchemaError: A new event uses a schema version
                this pipeline doesn't know.
        """
        newer = fetch_one(
            self._conn,
            SchemaVersion,
            """select min(schema_version) as v from public.events
               where id > %s and schema_version <> %s""",
            (after, SUPPORTED_SCHEMA_VERSION),
        ).v
        if newer is not None:
            raise UnsupportedSchemaError(
                f"events use schema version {newer}; this pipeline reads "
                f"version {SUPPORTED_SCHEMA_VERSION}"
            )

        self._conn.execute("truncate analytics.stg_events")
        self._conn.execute(
            """insert into analytics.stg_events (
                   event_id, event_uuid, event_type, occurred_at, visitor_id, path,
                   art_piece_id, image_id, image_position, filter, referrer_host,
                   device_class, is_bot, run_id)
               select id, event_uuid, event_type, occurred_at, visitor_id, path,
                      art_piece_id, image_id, image_position, filter, referrer_host,
                      device_class, is_bot, %s
               from public.events
               where id > %s
               order by id""",
            (run_id, after),
        )
        staged = fetch_one(
            self._conn,
            StagedRange,
            """select count(*) as events_read, coalesce(max(event_id), %s) as watermark_to
               from analytics.stg_events""",
            (after,),
        )
        return ExtractResult(
            watermark_from=after,
            watermark_to=staged.watermark_to,
            events_read=staged.events_read,
        )
