-- The store's tables the pipeline reads and writes, for the tests.
-- They mirror the Laravel migrations in ../database/migrations, with
-- only the columns the pipeline uses. The contract is
-- docs/events.md and docs/data-model.md: change both sides together.

create table users (
    id bigserial primary key
);

create table series (
    id bigserial primary key,
    name text not null,
    slug text not null unique
);

create table art_pieces (
    id bigserial primary key,
    name text not null,
    price_cents integer not null,
    status text not null default 'draft',
    series_id bigint references series on delete set null,
    gallery_position integer,
    is_scene boolean not null default false
);

create table characters (
    id bigserial primary key,
    name text not null,
    slug text not null unique
);

create table art_piece_view_counts (
    art_piece_id bigint primary key references art_pieces on delete cascade,
    views integer not null,
    visitors integer not null,
    published_at timestamptz not null
);

create table art_piece_images (
    id bigserial primary key,
    art_piece_id bigint not null references art_pieces on delete cascade,
    path text not null,
    position integer not null
);

create table orders (
    id bigserial primary key,
    status text not null,
    placed_at timestamptz
);

create table order_items (
    id bigserial primary key,
    order_id bigint not null references orders on delete cascade,
    art_piece_id bigint references art_pieces on delete set null,
    voided_at timestamptz
);

create table events (
    id bigserial primary key,
    event_uuid uuid not null unique,
    schema_version smallint not null default 1,
    event_type varchar(20) not null,
    occurred_at timestamptz not null,
    visitor_id uuid not null,
    path varchar(255) not null,
    art_piece_id bigint,
    image_id bigint,
    image_position smallint,
    filter varchar(80),
    referrer_host varchar(255),
    device_class varchar(10) not null,
    is_bot boolean not null default false
);

create table pipeline_runs (
    id bigserial primary key,
    trigger varchar(10) not null,
    requested_by_user_id bigint references users on delete set null,
    status varchar(10) not null default 'requested',
    requested_at timestamptz not null,
    started_at timestamptz,
    finished_at timestamptz,
    watermark_from bigint,
    watermark_to bigint,
    events_read integer,
    events_loaded integer,
    failed_check varchar(80),
    error text
);
create unique index pipeline_runs_one_active on pipeline_runs ((true))
    where status in ('requested', 'running');

create table stats_snapshots (
    id bigserial primary key,
    pipeline_run_id bigint not null references pipeline_runs on delete cascade,
    payload jsonb not null,
    published_at timestamptz not null
);
