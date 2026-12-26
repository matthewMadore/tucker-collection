"""Tests for tucker_analytics.transform.bot_filter."""

from tests.helpers import insert_event, stage, staged
from tucker_analytics.transform import BotFilter
from tucker_analytics.types import Connection


def test_bot_events_are_marked_and_people_are_kept(conn: Connection) -> None:
    person = insert_event(conn)
    bot = insert_event(conn, is_bot=True)
    stage(conn)

    assert BotFilter(conn).apply() == 1

    rows = staged(conn)
    assert rows[bot]["excluded_reason"] == "bot"
    assert rows[person]["excluded_reason"] is None


def test_running_it_again_marks_nothing_new(conn: Connection) -> None:
    insert_event(conn, is_bot=True)
    stage(conn)
    bots = BotFilter(conn)
    bots.apply()

    assert bots.apply() == 0
