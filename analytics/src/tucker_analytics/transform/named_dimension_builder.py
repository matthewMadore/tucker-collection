"""Keeps a dimension of named things (series, characters) up to date."""

from typing import ClassVar

from psycopg import sql

from tucker_analytics.types import Connection


class NamedDimensionBuilder:
    """Copies a store table of names and slugs into a type 1 dimension.

    Type 1: a rename overwrites, so the Stats page always shows the
    current name. Rows deleted in the store are kept, since older facts
    still point at them. Subclasses name the two tables.
    """

    source: ClassVar[str]
    """The store's table (in ``public``), with id, name and slug."""

    dimension: ClassVar[str]
    """The dimension (in ``analytics``)."""

    key: ClassVar[str]
    """The dimension's key column, holding the store's id."""

    def __init__(self, conn: Connection) -> None:
        """Set the connection."""
        self._conn = conn

    def build(self) -> int:
        """Add new rows and rename changed ones; return how many."""
        query = sql.SQL(
            """insert into {dimension} ({key}, name, slug)
               select id, name, slug from {source}
               on conflict ({key}) do update
                   set name = excluded.name, slug = excluded.slug
                   where ({table}.name, {table}.slug)
                         is distinct from (excluded.name, excluded.slug)"""
        ).format(
            dimension=sql.Identifier("analytics", self.dimension),
            table=sql.Identifier(self.dimension),
            key=sql.Identifier(self.key),
            source=sql.Identifier("public", self.source),
        )
        return self._conn.execute(query).rowcount


class SeriesDimensionBuilder(NamedDimensionBuilder):
    """Keeps analytics.dim_series up to date with the store's series."""

    source: ClassVar[str] = "series"
    dimension: ClassVar[str] = "dim_series"
    key: ClassVar[str] = "series_id"


class CharacterDimensionBuilder(NamedDimensionBuilder):
    """Keeps analytics.dim_character up to date with the store."""

    source: ClassVar[str] = "characters"
    dimension: ClassVar[str] = "dim_character"
    key: ClassVar[str] = "character_id"
