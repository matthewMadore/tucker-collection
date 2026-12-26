"""Photo opens by position, per piece."""

from typing import ClassVar

from tucker_analytics.marts.mart import FACTS_IN_WINDOW, Mart


class PhotoPositionMart(Mart):
    """How often each photo position of a piece was opened, and share.

    Position 0 is the cover. Positions are stored with the event, since
    photos can be reordered later.
    """

    name: ClassVar[str] = "mart_photo_position"

    def select(self) -> str:
        """Return the photo position query."""
        return f"""
            with opens as (
                select art_piece_id as piece_id, image_position, count(*) as opens
                from ({FACTS_IN_WINDOW}) as facts
                where event_type = 'photo_view'
                group by art_piece_id, image_position)
            select piece_id, image_position, opens,
                   round(opens::numeric / sum(opens) over (partition by piece_id), 4) as share
            from opens"""
