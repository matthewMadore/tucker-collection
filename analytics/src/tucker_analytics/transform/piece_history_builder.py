"""Keeps the piece dimension's history (SCD type 2)."""

from datetime import datetime

from tucker_analytics.models import HistoryChange
from tucker_analytics.types import Connection

CURRENT_PIECES = """
    select id as piece_id, name, series_id, price_cents, status, gallery_position,
           is_scene,
           md5(json_build_array(
               name, series_id, price_cents, status, gallery_position, is_scene)::text)
               as row_hash
    from public.art_pieces"""
"""The store's pieces now, with a hash of the tracked columns."""

BEGINNING = "0001-01-01 00:00:00+00"
"""When a piece's first version starts: as early as Python can read.

Postgres has -infinity, but Python's datetime stops at year 1, so
reading -infinity back would fail."""


class PieceHistoryBuilder:
    """Keeps analytics.dim_piece's history (slowly changing type 2).

    Each run compares the store's pieces with their current versions,
    by a hash of the tracked columns (name, series, price, status,
    gallery rank, scene):

    - changed: the current version is closed (valid_to = now) and a new
      one opened (valid_from = now);
    - deleted from the store: the current version is closed;
    - new: a first version is opened, valid from the BEGINNING, so
      events from before the pipeline first saw the piece find it.

    Changes are seen when a run happens, so two changes within the same
    hour become one version. That's precise enough for hourly stats.
    """

    def __init__(self, conn: Connection) -> None:
        """Set the connection."""
        self._conn = conn

    def build(self, now: datetime) -> HistoryChange:
        """Bring the history up to date as of ``now``.

        Args:
            now: When the run started; versions change at this moment.

        Returns:
            How many versions were closed and opened.
        """
        closed = self._conn.execute(
            f"""update analytics.dim_piece d
                set valid_to = %(now)s, is_current = false
                where d.is_current
                  and not exists (
                      select 1 from ({CURRENT_PIECES}) as current
                      where current.piece_id = d.piece_id and current.row_hash = d.row_hash)""",
            {"now": now},
        ).rowcount
        opened = self._conn.execute(
            f"""insert into analytics.dim_piece (
                    piece_id, name, series_id, price_cents, status, gallery_position,
                    is_scene, row_hash,
                    valid_from, valid_to, is_current)
                select current.*,
                       case when exists (
                                select 1 from analytics.dim_piece seen
                                where seen.piece_id = current.piece_id)
                            then %(now)s::timestamptz
                            else %(beginning)s::timestamptz end,
                       null, true
                from ({CURRENT_PIECES}) as current
                where not exists (
                    select 1 from analytics.dim_piece d
                    where d.piece_id = current.piece_id and d.is_current)""",
            {"now": now, "beginning": BEGINNING},
        ).rowcount
        return HistoryChange(closed=closed, opened=opened)
