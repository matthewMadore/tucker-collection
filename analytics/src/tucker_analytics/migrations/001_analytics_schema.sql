-- The pipeline's own schema. Everything the pipeline builds lives in
-- "analytics"; the store's tables (events, pipeline_runs,
-- stats_snapshots, art_pieces, ...) stay in "public", owned by Laravel.
-- The migrations runner creates the schema itself (it keeps its record
-- of applied migrations there), so this only documents it.
comment on schema analytics is
    'Tucker Analytics: staging, star schema and marts built from public.events';
