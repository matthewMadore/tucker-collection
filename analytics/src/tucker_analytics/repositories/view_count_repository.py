"""The store's art_piece_view_counts table, for "Most viewed"."""

from datetime import datetime

from tucker_analytics.types import Connection


class ViewCountRepository:
    """Writes the store's art_piece_view_counts table.

    The gallery's "Most viewed" sort reads it. Each publish replaces it
    whole from the live piece mart (the period's views, bots and
    double-fires removed), so a piece nobody viewed lately has no row.
    """

    def __init__(self, conn: Connection) -> None:
        """Set the connection."""
        self._conn = conn

    def replace(self, published_at: datetime) -> int:
        """Replace every count with the live mart's; return how many."""
        self._conn.execute("delete from public.art_piece_view_counts")
        return self._conn.execute(
            """insert into public.art_piece_view_counts
                   (art_piece_id, views, visitors, published_at)
               select stats.piece_id, stats.views, stats.visitors, %s
               from analytics.mart_piece_stats stats
               where stats.views > 0
                 and exists (select 1 from public.art_pieces piece
                             where piece.id = stats.piece_id)""",
            (published_at,),
        ).rowcount
