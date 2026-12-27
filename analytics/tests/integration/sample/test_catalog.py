"""Tests for tucker_analytics.sample.catalog."""

from tests.helpers import insert_character, insert_image, insert_piece, insert_series
from tucker_analytics.sample import Catalog, SamplePiece
from tucker_analytics.types import Connection


def test_the_catalog_is_the_gallery_and_the_filter_menu(conn: Connection) -> None:
    owl = insert_piece(conn, "Owl")
    held = insert_piece(conn, "Held", status="held")
    insert_piece(conn, "Draft", status="draft")
    insert_piece(conn, "Sold", status="sold")
    second, first = insert_image(conn, owl, position=1), insert_image(conn, owl, position=0)
    insert_series(conn, "The Simpsons")
    insert_character(conn, "Sideshow Bob")

    catalog = Catalog.load(conn)

    assert catalog.pieces == (SamplePiece(owl, (first, second)), SamplePiece(held, ()))
    assert catalog.filters == ("all", "the-simpsons", "character:sideshow-bob", "sold")
