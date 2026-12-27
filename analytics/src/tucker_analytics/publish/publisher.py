"""Swaps the checked marts in and publishes the Stats snapshot."""

from collections.abc import Sequence
from datetime import datetime

from psycopg import sql

from tucker_analytics.marts import BUILD_PREFIX, Mart
from tucker_analytics.publish.snapshot_builder import SnapshotBuilder
from tucker_analytics.repositories import (
    MartRepository,
    SnapshotRepository,
    ViewCountRepository,
)
from tucker_analytics.types import Connection


class Publisher:
    """The "publish" of write-audit-publish.

    Runs only after the quality gate passed, inside the run's
    transaction: each build table replaces its live mart (drop and
    rename, so readers see the old or the new one, never half of each),
    then the Stats page's snapshot is built from the live marts and
    stored, and the gallery's view counts ("Most viewed") replaced. Old
    snapshots beyond ``keep`` are deleted.
    """

    def __init__(self, conn: Connection) -> None:
        """Set the connection."""
        self._conn = conn

    def publish(self, marts: Sequence[Mart], run_id: int, now: datetime, keep: int) -> int:
        """Swap the marts in and store the snapshot.

        Args:
            marts: The marts that were built and checked.
            run_id: The run publishing them.
            now: The snapshot's publish time ("Last updated").
            keep: How many snapshots to keep.

        Returns:
            The new snapshot's id.
        """
        for mart in marts:
            live = sql.Identifier("analytics", mart.name)
            self._conn.execute(sql.SQL("drop table if exists {}").format(live))
            self._conn.execute(
                sql.SQL("alter table {} rename to {}").format(
                    sql.Identifier("analytics", BUILD_PREFIX + mart.name),
                    sql.Identifier(mart.name),
                )
            )
        snapshots = SnapshotRepository(self._conn)
        payload = SnapshotBuilder(MartRepository(self._conn)).build()
        snapshot_id = snapshots.add(run_id, payload, now)
        snapshots.prune(keep)
        ViewCountRepository(self._conn).replace(now)
        return snapshot_id
