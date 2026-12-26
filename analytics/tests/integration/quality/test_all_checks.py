"""Tests for tucker_analytics.quality: every check together."""

import pytest

from tests.helpers import CONTEXT, build_all, insert_event, insert_piece
from tucker_analytics.quality import ALL_CHECKS, QualityGate, QualityGateError
from tucker_analytics.types import Connection


def test_a_normal_run_passes_the_whole_gate(conn: Connection) -> None:
    piece = insert_piece(conn)
    insert_event(conn, art_piece_id=piece)
    insert_event(conn, event_type="photo_view", art_piece_id=piece, image_id=1, image_position=1)
    insert_event(conn, is_bot=True)
    build_all(conn)

    results = QualityGate(ALL_CHECKS).evaluate(conn, CONTEXT)

    assert all(result.passed for result in results)


def test_broken_data_is_stopped_at_the_gate(conn: Connection) -> None:
    insert_event(conn)
    build_all(conn)
    conn.execute("delete from analytics.fact_event")

    with pytest.raises(QualityGateError) as raised:
        QualityGate(ALL_CHECKS).evaluate(conn, CONTEXT)

    assert raised.value.failed.name == "row_count"
