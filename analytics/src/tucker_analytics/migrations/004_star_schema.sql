-- The star schema: one fact table of cleaned events, and the dimensions
-- it points to. Facts are loaded incrementally (each run adds its new
-- events); dimensions are kept up to date from the store each run.

-- One row per day, in the store's time zone.
create table analytics.dim_date (
    date_key integer primary key,          -- 20261220
    date date not null unique,
    year smallint not null,
    quarter smallint not null,
    month smallint not null,
    day smallint not null,
    iso_week smallint not null,
    weekday smallint not null,             -- 1 = Monday ... 7 = Sunday
    weekday_name text not null,
    is_weekend boolean not null
);

-- Series, type 1: always the current name (renames overwrite).
create table analytics.dim_series (
    series_id bigint primary key,
    name text not null,
    slug text not null
);

-- Pieces, slowly changing dimension type 2: a new row (version) each
-- time a tracked column changes, so facts keep pointing at the piece as
-- it was when the event happened.
create table analytics.dim_piece (
    piece_key bigserial primary key,
    piece_id bigint not null,
    name text not null,
    series_id bigint,
    price_cents integer not null,
    status text not null,
    gallery_position integer,              -- the admin's rank, null if unranked
    row_hash text not null,                -- md5 of the tracked columns
    valid_from timestamptz not null,       -- 0001-01-01 for a piece's first version
    valid_to timestamptz,                  -- null while current
    is_current boolean not null
);
create unique index dim_piece_one_current on analytics.dim_piece (piece_id) where is_current;
create index dim_piece_by_piece_and_time on analytics.dim_piece (piece_id, valid_from);

-- One row per cleaned event (bots and double-fires left out).
create table analytics.fact_event (
    event_id bigint primary key,           -- public.events.id: reloading can't duplicate
    event_type text not null,
    occurred_at timestamptz not null,
    date_key integer not null references analytics.dim_date,
    visitor_id uuid not null,
    session_number integer not null,
    session_id text not null,              -- visitor_id-session_number
    piece_key bigint references analytics.dim_piece,
    art_piece_id bigint,                   -- kept even if the piece was never captured
    series_id bigint,                      -- the piece's series at the time
    image_id bigint,
    image_position smallint,
    filter text,
    referrer_host text,
    device_class text not null,
    run_id bigint not null
);
create index fact_event_by_time on analytics.fact_event (occurred_at);
create index fact_event_by_visitor on analytics.fact_event (visitor_id, occurred_at);
