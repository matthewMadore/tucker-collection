"""Type aliases shared by the pipeline."""

from collections.abc import Mapping, Sequence

import psycopg

Row = dict[str, object]
"""A row read without a dataclass: values are objects until checked.

Reads that use their values go through database.fetch_one/fetch_all
with a dataclass instead, so every column has a real type."""

Connection = psycopg.Connection[Row]

type Params = Sequence[object] | Mapping[str, object]
"""Query parameters: positional (%s) or named (%(name)s)."""
