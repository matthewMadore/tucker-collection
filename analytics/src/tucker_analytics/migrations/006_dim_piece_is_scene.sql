-- Whether a piece is a scene (a set of drawings from one scene, as one
-- listing) is tracked in its history like its price and status, so a
-- fact keeps whether its piece was a scene when it happened. Adding it
-- to the tracked columns changes every piece's hash, so the first run
-- after this opens one new version per piece (nothing else changes).
alter table analytics.dim_piece add column is_scene boolean not null default false;
