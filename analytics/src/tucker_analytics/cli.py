"""Command-line interface: ``tucker-analytics <command>``."""

import argparse
from collections.abc import Callable, Sequence

from tucker_analytics.database import connect, run_migrations
from tucker_analytics.logging_config import configure_logging
from tucker_analytics.settings import Settings

type Command = Callable[[argparse.Namespace, Settings], int]


def migrate(args: argparse.Namespace, settings: Settings) -> int:
    """Create or update the analytics schema."""
    with connect(settings.database_url) as conn:
        applied = run_migrations(conn)
    print(f"Applied {len(applied)} migration(s).")
    return 0


def build_parser() -> argparse.ArgumentParser:
    """Return the parser for every command."""
    parser = argparse.ArgumentParser(
        prog="tucker-analytics",
        description="The data pipeline behind The Tucker Collection's Stats page.",
    )
    commands = parser.add_subparsers(required=True, metavar="command")
    commands.add_parser("migrate", help=migrate.__doc__).set_defaults(handler=migrate)
    return parser


def main(argv: Sequence[str] | None = None) -> int:
    """Run one command and return its exit code."""
    configure_logging()
    args = build_parser().parse_args(argv)
    command: Command = args.handler
    return command(args, Settings.from_env())
