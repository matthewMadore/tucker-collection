"""One pipeline run, from new events to the published Stats snapshot."""

import logging
from datetime import datetime
from zoneinfo import ZoneInfo

from tucker_analytics.extract import EventExtractor
from tucker_analytics.marts import ALL_MARTS, MartBuilder
from tucker_analytics.models import CheckContext, MartWindow, PipelineRun, RunSummary
from tucker_analytics.publish import Publisher
from tucker_analytics.quality import ALL_CHECKS, QualityGate
from tucker_analytics.repositories import RunRepository
from tucker_analytics.settings import Settings
from tucker_analytics.transform import (
    BotFilter,
    CharacterDimensionBuilder,
    DateDimensionBuilder,
    Deduplicator,
    FactBuilder,
    PieceHistoryBuilder,
    SeriesDimensionBuilder,
    Sessionizer,
)
from tucker_analytics.types import Connection

logger = logging.getLogger(__name__)


class Pipeline:
    """One run, from the store's new events to the published snapshot.

    Every step runs in one transaction, so a run is all or nothing: if
    any step fails, or the quality gate stops it, everything it did is
    rolled back (staging, facts, dimensions, visit state, marts) and
    the Stats page keeps the last good snapshot.

    Steps: extract → clean (bots, double-fires, visits) → dimensions →
    facts → marts (write) → quality gate (audit) → publish.
    """

    def __init__(self, conn: Connection, settings: Settings) -> None:
        """Set the connection and settings."""
        self._conn = conn
        self._settings = settings

    def run(self, run: PipelineRun, now: datetime) -> RunSummary:
        """Run every step for ``run`` and publish.

        Args:
            run: The claimed run.
            now: When the run started; versions change and the
                snapshot is published at this moment.

        Returns:
            What the run read and loaded.

        Raises:
            QualityGateError: A data-quality check failed; nothing was
                published.
        """
        conn, settings = self._conn, self._settings
        today = now.astimezone(ZoneInfo(settings.timezone)).date()
        window = MartWindow.ending(today, settings)

        with conn.transaction():
            extracted = EventExtractor(conn).extract(run.id, RunRepository(conn).last_watermark())
            bots = BotFilter(conn).apply()
            duplicates = Deduplicator(conn, settings.duplicate_seconds).apply()
            visits = Sessionizer(conn, settings.session_gap_minutes).apply()

            SeriesDimensionBuilder(conn).build()
            CharacterDimensionBuilder(conn).build()
            DateDimensionBuilder(conn, settings.timezone).build(today, settings.period_days)
            PieceHistoryBuilder(conn).build(now)
            loaded = FactBuilder(conn, settings.timezone).build()

            MartBuilder(conn).build(ALL_MARTS, window)
            QualityGate(ALL_CHECKS).evaluate(
                conn, CheckContext(run.id, window, now, settings.freshness_days)
            )
            Publisher(conn).publish(ALL_MARTS, run.id, now, settings.snapshots_kept)

        logger.info(
            "run=%d read=%d bots=%d duplicates=%d new_visits=%d loaded=%d watermark=%d",
            run.id,
            extracted.events_read,
            bots,
            duplicates,
            visits,
            loaded,
            extracted.watermark_to,
        )
        return RunSummary(
            watermark_from=extracted.watermark_from,
            watermark_to=extracted.watermark_to,
            events_read=extracted.events_read,
            events_loaded=loaded,
        )
