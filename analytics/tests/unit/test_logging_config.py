"""Tests for tucker_analytics.logging_config."""

import json
import logging
import sys
from types import TracebackType

from tucker_analytics.logging_config import JsonFormatter, configure_logging

type ExcInfo = tuple[type[BaseException], BaseException, TracebackType | None]


def record(message: str, exc_info: ExcInfo | None = None) -> logging.LogRecord:
    return logging.LogRecord(
        "tucker_analytics.test", logging.INFO, __file__, 1, message, (), exc_info
    )


def test_a_record_becomes_one_line_of_json() -> None:
    line = JsonFormatter().format(record("run=7 events=12"))

    assert "\n" not in line
    parsed = json.loads(line)
    assert parsed["level"] == "INFO"
    assert parsed["logger"] == "tucker_analytics.test"
    assert parsed["message"] == "run=7 events=12"
    assert parsed["at"].endswith("+00:00")
    assert "exception" not in parsed


def test_an_exception_is_included() -> None:
    try:
        raise RuntimeError("boom")
    except RuntimeError:
        error, value, traceback = sys.exc_info()
        assert error is not None and value is not None
        parsed = json.loads(JsonFormatter().format(record("failed", (error, value, traceback))))

    assert "RuntimeError: boom" in parsed["exception"]


def test_the_pipeline_logs_info_and_everything_else_warnings() -> None:
    configure_logging()

    assert logging.getLogger("tucker_analytics").getEffectiveLevel() == logging.INFO
    assert logging.getLogger("psycopg").getEffectiveLevel() == logging.WARNING
    assert isinstance(logging.getLogger().handlers[0].formatter, JsonFormatter)
