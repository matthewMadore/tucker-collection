"""Tests for tucker_analytics.transform.named_dimension_builder."""

from tests.helpers import NameAndSlug, insert_character, insert_series
from tucker_analytics.database import fetch_all
from tucker_analytics.transform import CharacterDimensionBuilder, SeriesDimensionBuilder
from tucker_analytics.types import Connection


def series(conn: Connection) -> list[tuple[str, str]]:
    rows = fetch_all(
        conn, NameAndSlug, "select name, slug from analytics.dim_series order by series_id"
    )
    return [(row.name, row.slug) for row in rows]


def test_new_series_are_added_and_renames_overwrite(conn: Connection) -> None:
    builder = SeriesDimensionBuilder(conn)
    simpsons = insert_series(conn, "The Simpsons")
    insert_series(conn, "Rugrats")
    assert builder.build() == 2

    conn.execute(
        "update public.series set name = 'The Simpsons (1989)' where id = %s", (simpsons,)
    )

    assert builder.build() == 1
    assert series(conn) == [("The Simpsons (1989)", "the-simpsons"), ("Rugrats", "rugrats")]


def test_unchanged_series_are_left_alone(conn: Connection) -> None:
    insert_series(conn, "Rugrats")
    builder = SeriesDimensionBuilder(conn)
    builder.build()

    assert builder.build() == 0


def test_a_series_deleted_in_the_store_is_kept(conn: Connection) -> None:
    gone = insert_series(conn, "Doug")
    SeriesDimensionBuilder(conn).build()
    conn.execute("delete from public.series where id = %s", (gone,))

    SeriesDimensionBuilder(conn).build()

    assert series(conn) == [("Doug", "doug")]


def characters(conn: Connection) -> list[tuple[str, str]]:
    rows = fetch_all(
        conn, NameAndSlug, "select name, slug from analytics.dim_character order by character_id"
    )
    return [(row.name, row.slug) for row in rows]


def test_characters_are_added_renamed_and_kept_after_deletion(conn: Connection) -> None:
    builder = CharacterDimensionBuilder(conn)
    bob = insert_character(conn, "Sideshow Bob")
    gone = insert_character(conn, "Krusty")
    assert builder.build() == 2
    assert builder.build() == 0

    conn.execute("update public.characters set name = 'Robert Terwilliger' where id = %s", (bob,))
    conn.execute("delete from public.characters where id = %s", (gone,))

    assert builder.build() == 1
    assert characters(conn) == [("Robert Terwilliger", "sideshow-bob"), ("Krusty", "krusty")]
