"""Views, photo opens, asks and messages per piece."""

from typing import ClassVar

from tucker_analytics.marts.mart import FACTS_IN_WINDOW, Mart
from tucker_analytics.marts.site_totals_mart import PAID_STATUSES


class PieceStatsMart(Mart):
    """Views, photo opens, asks and messages per piece, for the period.

    Rates are visitors who did a step out of visitors who viewed the
    piece, and are null until at least ``min_rate_visitors`` viewed it
    (a rate from three visitors is noise). Names and series are the
    piece's current ones; pieces deleted from the store are left out.
    A piece is sold if its status is sold or it has a paid order.
    """

    name: ClassVar[str] = "mart_piece_stats"

    def select(self) -> str:
        """Return the per-piece query."""
        return f"""
            with facts as ({FACTS_IN_WINDOW} and art_piece_id is not null),
            per_piece as (
                select art_piece_id as piece_id,
                       count(*) filter (where event_type = 'page_view') as views,
                       count(distinct visitor_id) filter (where event_type = 'page_view')
                           as visitors,
                       count(*) filter (where event_type = 'photo_view') as photo_opens,
                       count(*) filter (where event_type = 'ask_clicked') as asks,
                       count(*) filter (where event_type = 'contact_sent') as messages,
                       count(distinct visitor_id) filter (where event_type = 'photo_view')
                           as browsing_visitors,
                       count(distinct visitor_id) filter (where event_type = 'ask_clicked')
                           as asking_visitors
                from facts
                group by art_piece_id)
            select per_piece.piece_id, piece.name, series.name as series_name,
                   views, visitors, photo_opens, asks, messages,
                   piece.status = 'sold' or exists (
                       select 1 from public.order_items item
                       join public.orders o on o.id = item.order_id
                       where item.art_piece_id = per_piece.piece_id
                         and item.voided_at is null
                         and o.status in {PAID_STATUSES}) as sold,
                   case when visitors >= %(min_rate_visitors)s
                        then round(browsing_visitors::numeric / visitors, 4) end
                       as browse_rate,
                   case when visitors >= %(min_rate_visitors)s
                        then round(asking_visitors::numeric / visitors, 4) end as ask_rate
            from per_piece
            join analytics.dim_piece piece
                on piece.piece_id = per_piece.piece_id and piece.is_current
            left join analytics.dim_series series on series.series_id = piece.series_id"""
