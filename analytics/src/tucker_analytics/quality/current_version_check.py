"""Each piece has exactly one current version."""

from typing import ClassVar

from tucker_analytics.models import CheckContext, CheckResult
from tucker_analytics.quality.check import Check
from tucker_analytics.types import Connection


class CurrentVersionCheck(Check):
    """Every piece in the store has exactly one current version.

    The piece history (type 2) must close a version before opening the
    next. Zero current versions means a piece is missing; two would
    double its stats.
    """

    name: ClassVar[str] = "current_versions"

    def run(self, conn: Connection, context: CheckContext) -> CheckResult:
        """Count store pieces without exactly one current version."""
        wrong = self.count(
            conn,
            """select count(*) as n from public.art_pieces piece
               where (select count(*) from analytics.dim_piece version
                      where version.piece_id = piece.id and version.is_current) <> 1""",
        )
        return self.result(wrong == 0, f"pieces without one current version={wrong}")
