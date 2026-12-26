"""Type aliases."""

from typing import Any

import psycopg

Row = dict[str, Any]
Connection = psycopg.Connection[Row]
