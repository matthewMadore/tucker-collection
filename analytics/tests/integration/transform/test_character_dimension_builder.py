"""Tests for tucker_analytics.transform.character_dimension_builder."""

from tests.helpers import NameAndSlug, insert_character
from tucker_analytics.database import fetch_all
from tucker_analytics.transform import CharacterDimensionBuilder
from tucker_analytics.types import Connection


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
