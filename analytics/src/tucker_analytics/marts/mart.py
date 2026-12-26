"""One reporting table the Stats page reads."""

from abc import ABC, abstractmethod
from typing import ClassVar

FACTS_IN_WINDOW = """
    select * from analytics.fact_event
    where date_key between %(start_key)s and %(end_key)s"""
"""The facts in the Stats page's period, for marts to select from."""


class Mart(ABC):
    """One reporting table the Stats page reads.

    A mart is a query over the star schema, rebuilt in full every run
    (the facts are incremental; the marts are small and always match
    the current period). Its SQL may use the window's named parameters:
    ``start_key``/``end_key`` (date keys), ``start_date``/``end_date``,
    ``tz`` and the thresholds (see MartWindow.params).
    """

    name: ClassVar[str]
    """The table's name in the analytics schema (mart_site_daily)."""

    @abstractmethod
    def select(self) -> str:
        """Return the SELECT that produces the mart's rows."""
