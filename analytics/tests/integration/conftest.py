"""A fresh database for every test: the store's tables, then ours."""

import os
from collections.abc import Iterator
from pathlib import Path
from urllib.parse import urlsplit

import psycopg
import pytest

from tucker_analytics.database import connect, run_migrations
from tucker_analytics.settings import Settings
from tucker_analytics.types import Connection

NAME = "analytics_test"
STORE_SCHEMA = Path(__file__).parent.parent / "fixtures" / "store_schema.sql"


@pytest.fixture(scope="session")
def database_url() -> str:
    """Create a separate test database and return its address."""
    url = os.environ["DATABASE_URL"]
    with psycopg.connect(url, autocommit=True) as conn:
        conn.execute(f"drop database if exists {NAME} with (force)")
        conn.execute(f"create database {NAME}")
    return urlsplit(url)._replace(path=f"/{NAME}").geturl()


@pytest.fixture
def store(database_url: str) -> Iterator[Connection]:
    """Return a connection to the store's empty tables, unmigrated."""
    with connect(database_url) as conn:
        conn.execute("drop schema if exists analytics cascade")
        conn.execute("drop schema public cascade")
        conn.execute("create schema public")
        conn.execute(STORE_SCHEMA.read_bytes())
        yield conn


@pytest.fixture
def conn(store: Connection) -> Connection:
    """Return a connection to the store's tables, migrated."""
    run_migrations(store)
    return store


@pytest.fixture
def settings(database_url: str) -> Settings:
    """Return settings for the test database, with days in UTC."""
    return Settings(database_url=database_url, timezone="UTC")
