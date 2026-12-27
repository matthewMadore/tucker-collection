"""What sample visitors can look at: the store's gallery right now."""

from dataclasses import dataclass
from typing import Self

from tucker_analytics.types import Connection


@dataclass(frozen=True)
class SamplePiece:
    """A gallery piece and its photos' ids, in display order."""

    id: int
    image_ids: tuple[int, ...]


@dataclass(frozen=True)
class Catalog:
    """The gallery's pieces and the Filter menu's choices.

    Attributes:
        pieces: Published and held pieces (what visitors can open).
        filters: Every Filter menu value: "all", series slugs,
            "character:<slug>", and "sold".
    """

    pieces: tuple[SamplePiece, ...]
    filters: tuple[str, ...]

    @classmethod
    def load(cls, conn: Connection) -> Self:
        """Read the store's gallery."""
        pieces = conn.execute(
            """select piece.id,
                      coalesce(array_agg(image.id order by image.position, image.id)
                               filter (where image.id is not null), '{}') as image_ids
               from public.art_pieces piece
               left join public.art_piece_images image on image.art_piece_id = piece.id
               where piece.status in ('published', 'held')
               group by piece.id
               order by piece.id"""
        ).fetchall()
        series = conn.execute("select slug from public.series order by slug").fetchall()
        characters = conn.execute("select slug from public.characters order by slug").fetchall()
        return cls(
            pieces=tuple(SamplePiece(row["id"], tuple(row["image_ids"])) for row in pieces),
            filters=(
                "all",
                *(row["slug"] for row in series),
                *(f"character:{row['slug']}" for row in characters),
                "sold",
            ),
        )
