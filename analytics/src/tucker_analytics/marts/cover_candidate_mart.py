"""Pieces whose most-opened photo isn't their cover."""

from typing import ClassVar

from tucker_analytics.marts.mart import Mart
from tucker_analytics.marts.photo_position_mart import PhotoPositionMart


class CoverCandidateMart(Mart):
    """Pieces whose most-opened photo isn't the cover (a hint).

    Only pieces with at least ``min_cover_opens`` photo opens, where one
    non-cover photo has at least ``min_cover_share`` of them. People may
    open a photo because it's interesting, not because it should be
    first, so the Stats page words this as a suggestion.
    """

    name: ClassVar[str] = "mart_cover_candidates"

    def select(self) -> str:
        """Return the cover candidate query."""
        return f"""
            with positions as ({PhotoPositionMart().select()}),
            totals as (
                -- sum() of integers is numeric in Postgres; counts stay integers.
                select piece_id, sum(opens)::integer as photo_opens
                from positions group by piece_id),
            best as (
                select distinct on (piece_id) piece_id, image_position, share
                from positions
                where image_position > 0
                order by piece_id, share desc, image_position)
            select best.piece_id, piece.name, best.image_position, best.share,
                   totals.photo_opens
            from best
            join totals using (piece_id)
            join analytics.dim_piece piece on piece.piece_id = best.piece_id and piece.is_current
            where totals.photo_opens >= %(min_cover_opens)s
              and best.share >= %(min_cover_share)s"""
