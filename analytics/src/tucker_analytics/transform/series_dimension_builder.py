"""Keeps the series dimension up to date."""

from typing import ClassVar

from tucker_analytics.transform.named_dimension_builder import NamedDimensionBuilder


class SeriesDimensionBuilder(NamedDimensionBuilder):
    """Keeps analytics.dim_series up to date with the store's series."""

    source: ClassVar[str] = "series"
    dimension: ClassVar[str] = "dim_series"
    key: ClassVar[str] = "series_id"
