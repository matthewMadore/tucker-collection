"""Loads cleaned events into the fact table."""

from tucker_analytics.types import Connection


class FactBuilder:
    """Loads the run's cleaned events into analytics.fact_event.

    Each kept staged event becomes one fact, pointing at:

    - its day in dim_date (in the store's time zone);
    - the version of its piece that was current when it happened (a
      view while a piece cost $250 keeps pointing at that version after
      a price change). Pieces the pipeline never saw get no key, but
      keep their store id.

    The event id is the fact's primary key, so loading the same events
    again adds nothing.
    """

    def __init__(self, conn: Connection, timezone: str) -> None:
        """Set the connection and the store's time zone."""
        self._conn = conn
        self._timezone = timezone

    def build(self) -> int:
        """Load the kept staged events; return how many were added."""
        cursor = self._conn.execute(
            """insert into analytics.fact_event (
                   event_id, event_type, occurred_at, date_key, visitor_id, session_number,
                   session_id, piece_key, art_piece_id, series_id, image_id, image_position,
                   filter, referrer_host, device_class, run_id)
               select s.event_id, s.event_type, s.occurred_at,
                      to_char((s.occurred_at at time zone %s)::date, 'YYYYMMDD')::integer,
                      s.visitor_id, s.session_number,
                      s.visitor_id::text || '-' || s.session_number,
                      piece.piece_key, s.art_piece_id, piece.series_id, s.image_id,
                      s.image_position, s.filter, s.referrer_host, s.device_class, s.run_id
               from analytics.stg_events s
               left join analytics.dim_piece piece
                   on piece.piece_id = s.art_piece_id
                  and s.occurred_at >= piece.valid_from
                  and s.occurred_at < coalesce(piece.valid_to, 'infinity')
               where s.excluded_reason is null
               on conflict (event_id) do nothing""",
            (self._timezone,),
        )
        return cursor.rowcount
