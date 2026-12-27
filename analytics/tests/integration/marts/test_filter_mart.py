"""Tests for tucker_analytics.marts.filter_mart."""

from tests.helpers import build_mart, insert_character, insert_event, insert_series
from tucker_analytics.marts import FilterMart
from tucker_analytics.types import Connection


def test_uses_per_filter_with_readable_labels(conn: Connection) -> None:
    insert_series(conn, "The Simpsons", "the-simpsons")
    insert_series(conn, "SpongeBob SquarePants", "spongebob")
    insert_character(conn, "SpongeBob", "spongebob")
    for value in (
        "all",
        "sold",
        "scenes",
        "the-simpsons",
        "the-simpsons",
        "gone-series",
        "spongebob",
        "character:spongebob",
        "character:spongebob",
        "character:gone",
    ):
        insert_event(conn, event_type="filter_used", filter=value)

    rows = build_mart(conn, FilterMart())

    assert {row["label"]: row["uses"] for row in rows} == {
        "All": 1,
        "Sold": 1,
        "Scenes": 1,
        "The Simpsons": 2,
        "gone-series": 1,
        "SpongeBob SquarePants": 1,
        "SpongeBob": 2,
        "character:gone": 1,
    }
