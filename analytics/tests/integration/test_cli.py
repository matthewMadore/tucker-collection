"""Tests for tucker_analytics.cli."""

import pytest

from tucker_analytics.cli import main
from tucker_analytics.types import Connection


def test_migrate_creates_the_schema_and_says_how_many_it_applied(
    store: Connection,
    database_url: str,
    monkeypatch: pytest.MonkeyPatch,
    capsys: pytest.CaptureFixture[str],
) -> None:
    monkeypatch.setenv("DATABASE_URL", database_url)

    assert main(["migrate"]) == 0
    first = capsys.readouterr().out
    assert main(["migrate"]) == 0

    assert first.startswith("Applied ") and "Applied 0 migration(s)." not in first
    assert capsys.readouterr().out == "Applied 0 migration(s).\n"


def test_a_command_is_required(capsys: pytest.CaptureFixture[str]) -> None:
    with pytest.raises(SystemExit) as exit_:
        main([])

    assert exit_.value.code == 2
    assert "command" in capsys.readouterr().err
