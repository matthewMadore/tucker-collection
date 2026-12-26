"""Tests for tucker_analytics.transform.date_dimension_builder."""

from datetime import UTC, date, datetime

from tests.helpers import insert_event, stage
from tucker_analytics.database import require_row
from tucker_analytics.transform import DateDimensionBuilder
from tucker_analytics.types import Connection


def days(conn: Connection) -> list[date]:
    return [row["date"] for row in conn.execute("select date from analytics.dim_date order by 1")]


def test_the_whole_period_is_filled_so_quiet_days_exist(conn: Connection) -> None:
    added = DateDimensionBuilder(conn, "UTC").build(today=date(2026, 12, 20), period_days=3)

    assert added == 3
    assert days(conn) == [date(2026, 12, 18), date(2026, 12, 19), date(2026, 12, 20)]


def test_older_staged_events_get_their_days_too(conn: Connection) -> None:
    insert_event(conn, occurred_at=datetime(2026, 12, 10, 9, tzinfo=UTC))
    stage(conn)

    DateDimensionBuilder(conn, "UTC").build(today=date(2026, 12, 12), period_days=1)

    assert days(conn) == [date(2026, 12, 10), date(2026, 12, 11), date(2026, 12, 12)]


def test_days_are_in_the_stores_time_zone(conn: Connection) -> None:
    # 2 am UTC on the 15th is still the evening of the 14th in Portland.
    insert_event(conn, occurred_at=datetime(2026, 12, 15, 2, tzinfo=UTC))
    stage(conn)

    DateDimensionBuilder(conn, "America/Los_Angeles").build(
        today=date(2026, 12, 15), period_days=1
    )

    assert days(conn)[0] == date(2026, 12, 14)


def test_each_day_has_its_calendar_attributes(conn: Connection) -> None:
    DateDimensionBuilder(conn, "UTC").build(today=date(2026, 12, 20), period_days=1)

    row = require_row(conn.execute("select * from analytics.dim_date").fetchone())
    assert row == {
        "date_key": 20261220,
        "date": date(2026, 12, 20),
        "year": 2026,
        "quarter": 4,
        "month": 12,
        "day": 20,
        "iso_week": 51,
        "weekday": 7,
        "weekday_name": "Sunday",
        "is_weekend": True,
    }


def test_building_again_adds_nothing(conn: Connection) -> None:
    builder = DateDimensionBuilder(conn, "UTC")
    builder.build(today=date(2026, 12, 20), period_days=5)

    assert builder.build(today=date(2026, 12, 20), period_days=5) == 0
