"""Tests for tucker_analytics.marts.mart_builder."""

from tests.helpers import WINDOW, column, insert_event, load_facts
from tucker_analytics.marts import ALL_MARTS, MartBuilder, SiteTotalsMart
from tucker_analytics.types import Connection


def tables(conn: Connection) -> set[str]:
    return set(
        column(
            conn,
            str,
            "select table_name from information_schema.tables where table_schema = 'analytics'",
        )
    )


def test_every_mart_is_built_into_its_build_table(conn: Connection) -> None:
    insert_event(conn)
    load_facts(conn)

    counts = MartBuilder(conn).build(ALL_MARTS, WINDOW)

    assert set(counts) == {mart.name for mart in ALL_MARTS}
    assert {f"build_{mart.name}" for mart in ALL_MARTS} <= tables(conn)
    assert counts["mart_site_totals"] == 1
    assert counts["mart_site_daily"] == 7


def test_live_marts_are_not_touched(conn: Connection) -> None:
    load_facts(conn)

    MartBuilder(conn).build([SiteTotalsMart()], WINDOW)

    assert "mart_site_totals" not in tables(conn)


def test_building_again_replaces_the_build_table(conn: Connection) -> None:
    insert_event(conn)
    load_facts(conn)
    builder = MartBuilder(conn)
    builder.build([SiteTotalsMart()], WINDOW)
    insert_event(conn)
    load_facts(conn)

    builder.build([SiteTotalsMart()], WINDOW)

    row = conn.execute("select page_views from analytics.build_mart_site_totals").fetchone()
    assert row is not None and row["page_views"] == 2
