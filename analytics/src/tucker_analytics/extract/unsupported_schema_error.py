"""Events written in a format this pipeline doesn't know yet."""


class UnsupportedSchemaError(Exception):
    """Events written in a format this pipeline doesn't know yet.

    The store bumps events.schema_version when a column changes meaning
    (docs/events.md). Rather than guess, the run stops, so the pipeline
    can be updated first.
    """
