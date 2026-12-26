"""Tests for tucker_analytics.repositories.snapshot_repository."""

from datetime import timedelta

from tests.helpers import NOON, insert_run
from tucker_analytics.repositories import SnapshotRepository
from tucker_analytics.types import Connection


def test_a_snapshot_is_stored_with_its_run_and_time(conn: Connection) -> None:
    run_id = insert_run(conn, status="running")

    snapshot_id = SnapshotRepository(conn).add(run_id, {"totals": {"visitors": 3}}, NOON)

    row = conn.execute(
        "select * from public.stats_snapshots where id = %s", (snapshot_id,)
    ).fetchone()
    assert row is not None
    assert (row["pipeline_run_id"], row["payload"], row["published_at"]) == (
        run_id,
        {"totals": {"visitors": 3}},
        NOON,
    )


def test_pruning_keeps_only_the_newest(conn: Connection) -> None:
    run_id = insert_run(conn, status="running")
    snapshots = SnapshotRepository(conn)
    ids = [snapshots.add(run_id, {}, NOON + timedelta(hours=hour)) for hour in range(5)]

    assert snapshots.prune(keep=2) == 3

    left = [row["id"] for row in conn.execute("select id from public.stats_snapshots order by id")]
    assert left == ids[-2:]
