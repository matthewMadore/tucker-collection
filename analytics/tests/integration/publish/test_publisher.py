"""Tests for tucker_analytics.publish.publisher."""

from datetime import timedelta

from tests.helpers import NOON, build_all, column, insert_event, insert_run, snapshots
from tucker_analytics.marts import ALL_MARTS
from tucker_analytics.publish import Publisher
from tucker_analytics.types import Connection


def analytics_tables(conn: Connection) -> set[str]:
    return set(
        column(
            conn,
            str,
            "select table_name from information_schema.tables where table_schema = 'analytics'",
        )
    )


def test_build_tables_become_the_live_marts_and_a_snapshot_is_stored(conn: Connection) -> None:
    insert_event(conn)
    build_all(conn)
    run_id = insert_run(conn, status="running")

    snapshot_id = Publisher(conn).publish(ALL_MARTS, run_id, NOON, keep=10)

    tables = analytics_tables(conn)
    assert {mart.name for mart in ALL_MARTS} <= tables
    assert not {name for name in tables if name.startswith("build_")}
    (stored,) = snapshots(conn)
    assert (stored.id, stored.published_at) == (snapshot_id, NOON)
    assert stored.payload["totals"]["page_views"] == 1


def test_publishing_again_replaces_the_live_marts_and_prunes_snapshots(conn: Connection) -> None:
    run_id = insert_run(conn, status="running")
    publisher = Publisher(conn)
    insert_event(conn)
    build_all(conn)
    publisher.publish(ALL_MARTS, run_id, NOON, keep=1)
    insert_event(conn)
    build_all(conn)

    publisher.publish(ALL_MARTS, run_id, NOON + timedelta(hours=1), keep=1)

    totals = conn.execute("select page_views from analytics.mart_site_totals").fetchone()
    assert totals is not None and totals["page_views"] == 2
    snapshots = conn.execute("select published_at from public.stats_snapshots").fetchall()
    assert [row["published_at"] for row in snapshots] == [NOON + timedelta(hours=1)]
