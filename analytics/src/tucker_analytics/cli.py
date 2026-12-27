"""Command-line interface: ``tucker-analytics <command>``."""

import argparse
import random
import signal
from collections.abc import Callable, Sequence
from datetime import UTC, datetime

from tucker_analytics.database import connect, run_migrations
from tucker_analytics.enums import RunStatus, RunTrigger
from tucker_analytics.logging_config import configure_logging
from tucker_analytics.pipeline import RunExecutor, Worker
from tucker_analytics.repositories import RunRepository
from tucker_analytics.sample import SampleEventGenerator
from tucker_analytics.settings import Settings

type Command = Callable[[Arguments, Settings], int]


class Arguments(argparse.Namespace):
    """The parsed command line, typed (argparse's Namespace is not)."""

    handler: Command
    visitors: int = 300
    days: int = 30
    seed: int | None = None


RECENT_RUNS = 10


def now() -> datetime:
    """Return the current time, in UTC."""
    return datetime.now(UTC)


def migrate(args: Arguments, settings: Settings) -> int:
    """Create or update the analytics schema."""
    with connect(settings.database_url) as conn:
        applied = run_migrations(conn)
    print(f"Applied {len(applied)} migration(s).")
    return 0


def request(args: Arguments, settings: Settings) -> int:
    """Ask the worker for a run, like the store's hourly schedule."""
    with connect(settings.database_url) as conn:
        run_id = RunRepository(conn).request(RunTrigger.CLI)
    print(
        "A run is already requested or running." if run_id is None else f"Requested run {run_id}."
    )
    return 0


def run(args: Arguments, settings: Settings) -> int:
    """Run the pipeline now, here, without the worker."""
    with connect(settings.database_url) as conn:
        run_migrations(conn)
        RunRepository(conn).request(RunTrigger.CLI)
        outcomes = RunExecutor(conn, settings, now).process_pending()
    for run_id, status in outcomes.items():
        print(f"Run {run_id} {status}.")
    if not outcomes:
        print("Nothing to run: another worker has the run.")
    return 1 if RunStatus.FAILED in outcomes.values() else 0


def sample(args: Arguments, settings: Settings) -> int:
    """Add fake visits to try the Stats page (never in production)."""
    if settings.is_production:
        print("Refusing: sample events would mix fake visits into real stats.")
        return 1
    with connect(settings.database_url) as conn:
        try:
            written = SampleEventGenerator(conn, random.Random(args.seed)).generate(
                args.visitors, args.days, now()
            )
        except LookupError as error:
            print(f"Nothing to visit: {error}.")
            return 1
    print(f"Added {written} sample events. Run `tucker-analytics run` to see them in Stats.")
    return 0


def status(args: Arguments, settings: Settings) -> int:
    """Show the most recent runs and how they went."""
    with connect(settings.database_url) as conn:
        runs = RunRepository(conn).recent(RECENT_RUNS)
    if not runs:
        print("No runs yet.")
    for run in runs:
        requested = run.requested_at.strftime("%Y-%m-%d %H:%M")
        line = f"{run.id:>5}  {requested}  {run.trigger:<8} {run.status:<9}"
        if run.status == RunStatus.SUCCEEDED:
            line += f"  read {run.events_read}, loaded {run.events_loaded}"
        if run.failed_check:
            line += f"  check {run.failed_check}"
        elif run.error:
            line += f"  {run.error[:60]}"
        print(line)
    return 0


def worker(args: Arguments, settings: Settings) -> int:
    """Run the worker until stopped: migrate, then handle requests."""
    with connect(settings.database_url) as conn:
        run_migrations(conn)
        runner = Worker(conn, RunExecutor(conn, settings, now), settings.poll_seconds)
        for stop_signal in (signal.SIGTERM, signal.SIGINT):
            signal.signal(stop_signal, lambda number, frame: runner.stop())
        runner.run()
    return 0


def build_parser() -> argparse.ArgumentParser:
    """Return the parser for every command."""
    parser = argparse.ArgumentParser(
        prog="tucker-analytics",
        description="The data pipeline behind The Tucker Collection's Stats page.",
    )
    commands = parser.add_subparsers(required=True, metavar="command")
    for command in (migrate, request, run, status, worker):
        commands.add_parser(command.__name__, help=command.__doc__).set_defaults(handler=command)
    sampler = commands.add_parser("sample", help=sample.__doc__)
    sampler.add_argument("--visitors", type=int, default=300, help="people (default 300)")
    sampler.add_argument("--days", type=int, default=30, help="over the last N days (default 30)")
    sampler.add_argument("--seed", type=int, help="the same events every time")
    sampler.set_defaults(handler=sample)
    return parser


def main(argv: Sequence[str] | None = None) -> int:
    """Run one command and return its exit code."""
    configure_logging()
    args = build_parser().parse_args(argv, namespace=Arguments())
    return args.handler(args, Settings.from_env())
