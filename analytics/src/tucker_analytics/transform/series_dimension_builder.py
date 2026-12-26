"""Keeps the series dimension up to date."""

from tucker_analytics.types import Connection


class SeriesDimensionBuilder:
    """Keeps analytics.dim_series up to date with the store's series.

    Type 1: a renamed series is overwritten, so the Stats page always
    shows the current name. Series deleted in the store are kept, since
    older facts still point at them.
    """

    def __init__(self, conn: Connection) -> None:
        """Set the connection."""
        self._conn = conn

    def build(self) -> int:
        """Add new series and rename changed ones; return how many."""
        cursor = self._conn.execute(
            """insert into analytics.dim_series (series_id, name, slug)
               select id, name, slug from public.series
               on conflict (series_id) do update
                   set name = excluded.name, slug = excluded.slug
                   where (dim_series.name, dim_series.slug)
                         is distinct from (excluded.name, excluded.slug)"""
        )
        return cursor.rowcount
