"""Database connections and the pipeline's migrations."""

import logging
from pathlib import Path

import psycopg
from psycopg.abc import QueryNoTemplate as Query
from psycopg.rows import RowMaker, class_row, dict_row

from tucker_analytics.rows import MigrationName
from tucker_analytics.types import Connection, Params, Row

MIGRATIONS = Path(__file__).parent / "migrations"

logger = logging.getLogger(__name__)


def connect(url: str) -> Connection:
    """Open a connection that returns rows as dictionaries.

    The connection is in autocommit mode: each step that must be all or
    nothing opens its own transaction with ``conn.transaction()``, and
    LISTEN only works outside one.

    Args:
        url: A libpq connection URL.

    Returns:
        The open connection.
    """
    return psycopg.connect(url, row_factory=object_row, autocommit=True)


def object_row(cursor: psycopg.Cursor[Row]) -> RowMaker[Row]:
    """Make rows dictionaries of objects (psycopg types the values Any).

    A value read this way has to be checked before it's used, so code
    that uses values reads them as dataclasses (fetch_one, fetch_all).
    """
    return dict_row(cursor)


def fetch_all[T](conn: Connection, row: type[T], query: Query, params: Params = ()) -> list[T]:
    """Return every row of a query as ``row``, a dataclass."""
    with conn.cursor(row_factory=class_row(row)) as cursor:
        return cursor.execute(query, params).fetchall()


def fetch_optional[T](
    conn: Connection, row: type[T], query: Query, params: Params = ()
) -> T | None:
    """Return a query's one row as ``row``, or None if none."""
    with conn.cursor(row_factory=class_row(row)) as cursor:
        return cursor.execute(query, params).fetchone()


def fetch_one[T](conn: Connection, row: type[T], query: Query, params: Params = ()) -> T:
    """Return a query's one row as ``row``.

    Raises:
        LookupError: The query returned no row.
    """
    found = fetch_optional(conn, row, query, params)
    if found is None:
        raise LookupError("expected one row")
    return found


def run_migrations(conn: Connection) -> list[str]:
    """Apply the pending migrations, in order, all or nothing.

    The pipeline owns the ``analytics`` schema; the store's tables in
    ``public`` belong to Laravel's migrations.

    Args:
        conn: An open connection.

    Returns:
        The names of the migrations applied now.
    """
    applied: list[str] = []
    with conn.transaction():
        conn.execute("create schema if not exists analytics")
        conn.execute(
            """create table if not exists analytics.migrations (
                   name text primary key,
                   applied_at timestamptz not null default now())"""
        )
        done = {
            row.name
            for row in fetch_all(conn, MigrationName, "select name from analytics.migrations")
        }
        for path in sorted(MIGRATIONS.glob("*.sql")):
            if path.name not in done:
                conn.execute(path.read_bytes())
                conn.execute("insert into analytics.migrations (name) values (%s)", (path.name,))
                applied.append(path.name)
    for name in applied:
        logger.info("applied migration %s", name)
    return applied
