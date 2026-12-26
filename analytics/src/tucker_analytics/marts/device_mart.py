"""Visitors by kind of device."""

from typing import ClassVar

from tucker_analytics.marts.mart import FACTS_IN_WINDOW, Mart


class DeviceMart(Mart):
    """Visitors by kind of device, and each kind's share.

    Shares are of the device counts' total, so a visitor on both a
    phone and a computer counts once in each.
    """

    name: ClassVar[str] = "mart_devices"

    def select(self) -> str:
        """Return the device query."""
        return f"""
            with per_device as (
                select device_class, count(distinct visitor_id) as visitors
                from ({FACTS_IN_WINDOW}) as facts
                group by device_class)
            select device_class, visitors,
                   round(visitors::numeric / sum(visitors) over (), 4) as share
            from per_device"""
