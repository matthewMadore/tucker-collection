"""The snapshot matches the contract the Stats page reads.

tests/fixtures/stats_snapshot.json is the one example of the payload
both sides check: this test checks the real builder's output has exactly
its shape, and the store's type check (resources/js/types/
stats-contract.ts) checks it fits the page's Stats type. Change it, the
builder and the page together.
"""

import json
from pathlib import Path

from tests.helpers import go_live, insert_character, insert_event, insert_piece, insert_series
from tucker_analytics.publish import SnapshotBuilder
from tucker_analytics.repositories import MartRepository
from tucker_analytics.types import Connection

CONTRACT = Path(__file__).parents[2] / "fixtures" / "stats_snapshot.json"

type Shape = dict[str, "Shape"] | list["Shape"] | str


def shape(value: object) -> Shape:
    """Return a value's shape: keys, lists' first item, leaf types.

    A null leaf matches any type (rates are null below the threshold),
    and whole numbers count as numbers like decimals do.
    """
    if isinstance(value, dict):
        return {str(key): shape(item) for key, item in value.items()}
    if isinstance(value, list):
        return [shape(value[0])] if value else []
    if value is None:
        return "null"
    if isinstance(value, bool):
        return "bool"
    if isinstance(value, int | float):
        return "number"
    return type(value).__name__


def same_shape(actual: Shape, expected: Shape) -> bool:
    """Return whether two shapes match, nulls matching anything."""
    if actual == "null" or expected == "null":
        return True
    if isinstance(actual, dict) and isinstance(expected, dict):
        return actual.keys() == expected.keys() and all(
            same_shape(actual[key], expected[key]) for key in actual
        )
    if isinstance(actual, list) and isinstance(expected, list):
        return len(actual) == len(expected) and all(map(same_shape, actual, expected, strict=True))
    return actual == expected


def test_the_builder_writes_exactly_the_contract_shape(conn: Connection) -> None:
    owl = insert_piece(conn, "Owl", series_id=insert_series(conn, "The Simpsons"))
    insert_character(conn, "Sideshow Bob")
    insert_event(conn, art_piece_id=owl, referrer_host="www.ebay.com", device_class="mobile")
    insert_event(conn, event_type="filter_used", filter="character:sideshow-bob")
    for position in (2, 2, 1):
        insert_event(
            conn,
            event_type="photo_view",
            art_piece_id=owl,
            image_id=position,
            image_position=position,
        )
    go_live(conn)

    payload = json.loads(json.dumps(SnapshotBuilder(MartRepository(conn)).build()))
    contract = json.loads(CONTRACT.read_text())

    assert all(payload[key] for key in ("daily", "funnel", "pieces", "series", "filters")), (
        "every list needs an item, so its items' shape is checked"
    )
    assert payload["referrers"] and payload["devices"] and payload["cover_candidates"]
    assert same_shape(shape(payload), shape(contract)), (shape(payload), shape(contract))


def test_a_different_shape_does_not_match() -> None:
    example = json.loads(CONTRACT.read_text())
    without_orders = {key: value for key, value in example.items() if key != "orders"}

    assert not same_shape(shape({**example, "orders": "0"}), shape(example))
    assert not same_shape(shape(without_orders), shape(example))
    assert same_shape(shape({"rate": None}), shape({"rate": 0.5}))
