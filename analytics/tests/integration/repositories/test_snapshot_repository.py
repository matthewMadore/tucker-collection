"""Tests for tucker_analytics.repositories.snapshot_repository."""

from datetime import timedelta

from tests.helpers import NOON, column, example_payload, insert_run, snapshots
from tucker_analytics.repositories import SnapshotRepository
from tucker_analytics.types import Connection


def test_a_snapshot_is_stored_with_its_run_and_time(conn: Connection) -> None:
    run_id = insert_run(conn, status="running")

    snapshot_id = SnapshotRepository(conn).add(run_id, example_payload(), NOON)

    (stored,) = snapshots(conn)
    assert (stored.id, stored.pipeline_run_id, stored.payload, stored.published_at) == (
        snapshot_id,
        run_id,
        example_payload(),
        NOON,
    )


def test_pruning_keeps_only_the_newest(conn: Connection) -> None:
    run_id = insert_run(conn, status="running")
    repository = SnapshotRepository(conn)
    ids = [
        repository.add(run_id, example_payload(), NOON + timedelta(hours=hour))
        for hour in range(5)
    ]

    assert repository.prune(keep=2) == 3

    left = column(conn, int, "select id from public.stats_snapshots order by id")
    assert left == ids[-2:]
