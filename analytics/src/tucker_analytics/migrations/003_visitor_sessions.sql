-- Each visitor's last kept event and visit number, so a visit that
-- spans two runs (2:55 and 3:05) continues instead of starting again.
-- Written by the sessionizer, in the same transaction as the run.
create table analytics.visitor_sessions (
    visitor_id uuid primary key,
    last_occurred_at timestamptz not null,
    session_number integer not null
);
