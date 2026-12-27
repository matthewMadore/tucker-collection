-- Characters, type 1 like series: always the current name. Labels the
-- Filter menu's character choices ("character:<slug>") on the Stats page.
create table analytics.dim_character (
    character_id bigint primary key,
    name text not null,
    slug text not null
);
