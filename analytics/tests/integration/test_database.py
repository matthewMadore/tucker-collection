"""Tests for tucker_analytics.database."""

from pathlib import Path

import pytest

from tucker_analytics.database import MIGRATIONS, require_row, run_migrations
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

    tables = store.execute(
        "select count(*) as n from information_schema.tables where table_schema = 'public'"
    ).fetchone()
    assert tables is not None
    assert tables["n"] == 10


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


def test_require_row_returns_the_row_or_raises() -> None:
    assert require_row({"id": 1}) == {"id": 1}

    with pytest.raises(LookupError):
        require_row(None)
