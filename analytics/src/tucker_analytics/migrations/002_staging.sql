-- Staging: a typed copy of the events one run reads (event id after the
-- watermark). Replaced every run. The cleaning steps mark rows instead
-- of deleting them, so every event read is accounted for:
--   excluded_reason: 'bot' or 'duplicate' (null = kept)
--   session_number:  set by the sessionizer for kept rows
create table analytics.stg_events (
    event_id bigint primary key,
    event_uuid uuid not null,
    event_type text not null,
    occurred_at timestamptz not null,
    visitor_id uuid not null,
    path text not null,
    art_piece_id bigint,
    image_id bigint,
    image_position smallint,
    filter text,
    referrer_host text,
    device_class text not null,
    is_bot boolean not null,
    run_id bigint not null,
    excluded_reason text check (excluded_reason in ('bot', 'duplicate')),
    session_number integer
);
