"""From looking to asking: visitors at each step."""

from typing import ClassVar

from tucker_analytics.marts.mart import FACTS_IN_WINDOW, Mart


class FunnelMart(Mart):
    """Visitors at each step from looking at a piece to asking about it.

    Each step counts distinct visitors who did it at least once in the
    period: viewed a piece, opened another photo, clicked "Ask about
    this piece", sent a message.
    """

    name: ClassVar[str] = "mart_funnel"

    def select(self) -> str:
        """Return the funnel query."""
        return f"""
            with facts as ({FACTS_IN_WINDOW}),
            steps (step_order, step, event_type) as (values
                (1, 'viewed_piece', 'page_view'),
                (2, 'opened_photo', 'photo_view'),
                (3, 'clicked_ask', 'ask_clicked'),
                (4, 'sent_message', 'contact_sent'))
            select steps.step_order, steps.step, count(distinct facts.visitor_id) as visitors
            from steps
            left join facts
                on facts.event_type = steps.event_type
               and (steps.step <> 'viewed_piece' or facts.art_piece_id is not null)
            group by steps.step_order, steps.step"""
