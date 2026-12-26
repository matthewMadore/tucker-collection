"""The store's stats_snapshots table: what the Stats page shows."""

from datetime import datetime
from typing import Any

from psycopg.types.json import Jsonb

from tucker_analytics.database import require_row
from tucker_analytics.types import Connection


class SnapshotRepository:
    """Writes the store's stats_snapshots table.

    The Stats page shows the newest snapshot. Only the newest ``keep``
    are kept; older ones are deleted.
    """

    def __init__(self, conn: Connection) -> None:
        """Set the connection."""
        self._conn = conn

    def add(self, run_id: int, payload: dict[str, Any], published_at: datetime) -> int:
        """Store a snapshot and return its id."""
        row = self._conn.execute(
            """insert into public.stats_snapshots (pipeline_run_id, payload, published_at)
               values (%s, %s, %s) returning id""",
            (run_id, Jsonb(payload), published_at),
        ).fetchone()
        snapshot_id: int = require_row(row)["id"]
        return snapshot_id

    def prune(self, keep: int) -> int:
        """Delete all but the newest ``keep``; return how many."""
        return self._conn.execute(
            """delete from public.stats_snapshots
               where id not in (
                   select id from public.stats_snapshots
                   order by published_at desc, id desc
                   limit %s)""",
            (keep,),
        ).rowcount
