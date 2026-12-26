"""Builds the marts into build tables: write-audit-publish's write."""

from collections.abc import Sequence

import psycopg
from psycopg import sql

from tucker_analytics.database import require_row
from tucker_analytics.marts.mart import Mart
from tucker_analytics.models import MartWindow
from tucker_analytics.types import Connection

BUILD_PREFIX = "build_"


class MartBuilder:
    """Builds each mart into ``analytics.build_<name>``.

    The live marts the Stats page reads aren't touched: the quality
    checks look at the build tables first, and only then are they
    swapped in (publish). This is the "write" of write-audit-publish.
    """

    def __init__(self, conn: Connection) -> None:
        """Set the connection."""
        self._conn = conn

    def build(self, marts: Sequence[Mart], window: MartWindow) -> dict[str, int]:
        """Rebuild each mart's build table for the window.

        Args:
            marts: The marts to build.
            window: The period and thresholds.

        Returns:
            Each mart's name and how many rows it has.
        """
        # CREATE TABLE AS can't take server-side parameters, so the
        # window's values are bound on the client (safely quoted).
        cursor = psycopg.ClientCursor(self._conn)
        counts: dict[str, int] = {}
        for mart in marts:
            table = sql.Identifier("analytics", BUILD_PREFIX + mart.name)
            cursor.execute(sql.SQL("drop table if exists {}").format(table))
            cursor.execute(
                sql.SQL("create table {} as {}").format(table, sql.SQL(mart.select())),
                window.params(),
            )
            row = self._conn.execute(
                sql.SQL("select count(*) as n from {}").format(table)
            ).fetchone()
            counts[mart.name] = require_row(row)["n"]
        cursor.close()
        return counts
