"""Keeps the character dimension up to date."""

from typing import ClassVar

from tucker_analytics.transform.named_dimension_builder import NamedDimensionBuilder


class CharacterDimensionBuilder(NamedDimensionBuilder):
    """Keeps analytics.dim_character up to date with the store."""

    source: ClassVar[str] = "characters"
    dimension: ClassVar[str] = "dim_character"
    key: ClassVar[str] = "character_id"
