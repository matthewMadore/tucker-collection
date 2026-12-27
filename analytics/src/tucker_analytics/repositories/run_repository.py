"""The store's pipeline_runs table: request, claim and finish runs."""

from tucker_analytics.database import fetch_all, fetch_one, fetch_optional
from tucker_analytics.enums import RunStatus, RunTrigger
from tucker_analytics.models import PipelineRun, RunSummary
from tucker_analytics.rows import InsertedId, PipelineRunRow, RunRecord, Watermark
from tucker_analytics.types import Connection

CHANNEL = "analytics_run"
"""The NOTIFY channel that wakes the worker (the store uses it too)."""

RUN_COLUMNS = "id, trigger, status, requested_at, started_at"


class RunRepository:
    """Reads and writes the store's pipeline_runs table.

    The store adds requests (hourly, or an admin's button); the worker
    claims them one at a time and records how each went. A partial
    unique index allows only one run requested or running at a time.
    """

    def __init__(self, conn: Connection) -> None:
        """Set the connection."""
        self._conn = conn

    def request(self, trigger: RunTrigger) -> int | None:
        """Ask for a run and wake the worker.

        Returns:
            The new run's id, or None when a run is already requested
            or running (it covers this request too).
        """
        with self._conn.transaction():
            inserted = fetch_optional(
                self._conn,
                InsertedId,
                """insert into public.pipeline_runs (trigger, status, requested_at)
                   values (%s, %s, now())
                   on conflict do nothing
                   returning id""",
                (trigger, RunStatus.REQUESTED),
            )
            if inserted is None:
                return None
            # Delivered when the transaction commits.
            self._conn.execute(f"notify {CHANNEL}")
        return inserted.id

    def claim_next(self) -> PipelineRun | None:
        """Mark the oldest requested run as running and return it.

        ``FOR UPDATE SKIP LOCKED`` makes this safe with more than one
        worker: each request is claimed by exactly one of them.

        Returns:
            The claimed run, or None when nothing is requested.
        """
        row = fetch_optional(
            self._conn,
            PipelineRunRow,
            f"""update public.pipeline_runs set status = %s, started_at = now()
                where id = (
                    select id from public.pipeline_runs
                    where status = %s
                    order by requested_at, id
                    limit 1
                    for update skip locked)
                returning {RUN_COLUMNS}""",
            (RunStatus.RUNNING, RunStatus.REQUESTED),
        )
        return None if row is None else PipelineRun.from_row(row)

    def fail_stale(self, minutes: int) -> int:
        """Fail runs still "running" long after they started.

        A run stays running if the worker stopped in the middle of it
        (a deploy, a crash). Left alone it would block every new
        request, so it's marked failed instead.

        Args:
            minutes: How long a run may take before it counts as stale.

        Returns:
            How many runs were failed.
        """
        return self._conn.execute(
            """update public.pipeline_runs
               set status = %s, finished_at = now(), error = %s
               where status = %s and started_at < now() - make_interval(mins => %s)""",
            (
                RunStatus.FAILED,
                f"interrupted: still running after {minutes} minutes",
                RunStatus.RUNNING,
                minutes,
            ),
        ).rowcount

    def last_watermark(self) -> int:
        """Return the last event id a successful run loaded, or 0."""
        return fetch_one(
            self._conn,
            Watermark,
            """select coalesce(max(watermark_to), 0) as watermark
               from public.pipeline_runs where status = %s""",
            (RunStatus.SUCCEEDED,),
        ).watermark

    def recent(self, limit: int) -> list[RunRecord]:
        """Return the newest runs, newest first, with their outcomes."""
        return fetch_all(
            self._conn,
            RunRecord,
            """select id, trigger, status, requested_at, finished_at,
                      events_read, events_loaded, failed_check, error
               from public.pipeline_runs
               order by requested_at desc, id desc
               limit %s""",
            (limit,),
        )

    def succeed(self, run_id: int, summary: RunSummary) -> None:
        """Record that a running run finished and published.

        Raises:
            LookupError: The run isn't running.
        """
        self._finish(
            run_id,
            """status = %s, watermark_from = %s, watermark_to = %s,
               events_read = %s, events_loaded = %s""",
            (
                RunStatus.SUCCEEDED,
                summary.watermark_from,
                summary.watermark_to,
                summary.events_read,
                summary.events_loaded,
            ),
        )

    def fail_at_check(self, run_id: int, check: str, error: str) -> None:
        """Record that a data-quality check stopped a running run.

        Args:
            run_id: The run.
            check: The check's name.
            error: What it found (no personal data); cut to 1,000
                characters.

        Raises:
            LookupError: The run isn't running.
        """
        self._finish(
            run_id,
            "status = %s, failed_check = %s, error = %s",
            (RunStatus.FAILED, check, error[:1000]),
        )

    def fail_with_error(self, run_id: int, error: str) -> None:
        """Record that a running run failed with an error (no check).

        Args:
            run_id: The run.
            error: What went wrong (no personal data); cut to 1,000
                characters.

        Raises:
            LookupError: The run isn't running.
        """
        self._finish(run_id, "status = %s, error = %s", (RunStatus.FAILED, error[:1000]))

    def _finish(self, run_id: int, assignments: str, values: tuple[object, ...]) -> None:
        """Set a running run's outcome and its finish time."""
        updated = self._conn.execute(
            f"""update public.pipeline_runs set {assignments}, finished_at = now()
                where id = %s and status = %s""",
            (*values, run_id, RunStatus.RUNNING),
        ).rowcount
        if updated == 0:
            raise LookupError(f"run {run_id} is not running")
