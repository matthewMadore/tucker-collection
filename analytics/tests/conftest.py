"""Fixtures for every test."""

import logging
from collections.abc import Iterator

import pytest


@pytest.fixture(autouse=True)
def reset_logging() -> Iterator[None]:
    """Remove log handlers a test added (the CLI configures logging).

    Otherwise a handler stays pointed at a test's captured stderr after
    pytest closes it.
    """
    yield
    logging.getLogger().handlers.clear()
