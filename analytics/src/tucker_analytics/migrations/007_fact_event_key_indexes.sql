-- Indexes on fact_event's dimension keys. The marts join facts to
-- dim_piece and dim_date by these, and PostgreSQL doesn't index a foreign
-- key's referencing column on its own; fact_event is the table that grows.
create index if not exists fact_event_by_piece on analytics.fact_event (piece_key);
create index if not exists fact_event_by_date on analytics.fact_event (date_key);
