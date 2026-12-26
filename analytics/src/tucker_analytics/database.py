"""Database connections and the pipeline's migrations."""

import logging
from pathlib import Path

import psycopg
from psycopg.rows import dict_row

from tucker_analytics.types import Connection, Row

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
    return psycopg.connect(url, row_factory=dict_row, autocommit=True)


def require_row(row: Row | None) -> Row:
    """Return the row, or raise if there is none.

    Raises:
        LookupError: There was no row.
    """
    if row is None:
        raise LookupError("expected one row")
    return row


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
        done = {row["name"] for row in conn.execute("select name from analytics.migrations")}
        for path in sorted(MIGRATIONS.glob("*.sql")):
            if path.name not in done:
                conn.execute(path.read_bytes())
                conn.execute("insert into analytics.migrations (name) values (%s)", (path.name,))
                applied.append(path.name)
    for name in applied:
        logger.info("applied migration %s", name)
    return applied
