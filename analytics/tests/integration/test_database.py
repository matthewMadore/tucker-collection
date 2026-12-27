"""Tests for tucker_analytics.database."""

from pathlib import Path

import pytest

from tests.helpers import value
from tucker_analytics.database import MIGRATIONS, fetch_one, fetch_optional, run_migrations
from tucker_analytics.rows import MigrationName
from tucker_analytics.types import Connection


def test_migrations_create_the_analytics_schema_and_record_themselves(store: Connection) -> None:
    applied = run_migrations(store)

    assert applied == sorted(path.name for path in MIGRATIONS.glob("*.sql"))
    assert applied[0] == "001_analytics_schema.sql"
    recorded = store.execute("select name from analytics.migrations order by name").fetchall()
    assert [row["name"] for row in recorded] == applied


def test_running_migrations_again_applies_nothing(store: Connection) -> None:
    run_migrations(store)

    assert run_migrations(store) == []


def test_the_store_tables_are_left_alone(store: Connection) -> None:
    run_migrations(store)

    assert (
        value(
            store,
            int,
            "select count(*) from information_schema.tables where table_schema = 'public'",
        )
        == 11
    )


def test_a_failing_migration_applies_nothing(
    store: Connection, monkeypatch: pytest.MonkeyPatch, tmp_path: Path
) -> None:
    folder = tmp_path
    (folder / "001_ok.sql").write_text("create table analytics.ok (id int)")
    (folder / "002_broken.sql").write_text("create table analytics.broken (")
    monkeypatch.setattr("tucker_analytics.database.MIGRATIONS", folder)

    with pytest.raises(Exception, match="syntax error"):
        run_migrations(store)

    schema = store.execute(
        "select count(*) as n from information_schema.schemata where schema_name = 'analytics'"
    ).fetchone()
    assert schema is not None
    assert schema["n"] == 0


def test_fetching_reads_rows_as_dataclasses_and_one_requires_a_row(conn: Connection) -> None:
    query = "select name from analytics.migrations where name = %s"

    assert fetch_one(conn, MigrationName, query, ("001_analytics_schema.sql",)) == MigrationName(
        "001_analytics_schema.sql"
    )
    assert fetch_optional(conn, MigrationName, query, ("999_missing.sql",)) is None
    with pytest.raises(LookupError):
        fetch_one(conn, MigrationName, query, ("999_missing.sql",))
