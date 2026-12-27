#!/usr/bin/env bash
#
# Copy the live site's content (series, characters, pieces, photos and the
# About page) into the local Sail app, replacing the local copies. Customers,
# orders, messages and users are never copied, so no buyer information lands
# on this computer.
#
# Runs on your Mac, from anywhere: ./scripts/pull-art.sh
# Needs: Sail running locally, and SSH access to the server (your IP in the
# security group).
#
# The live site is only read. Before replacing anything, the local database
# is backed up to storage/app/private/backups/.
#
# Settings (environment variables, defaults shown):
#   TC_SSH_KEY   ~/.ssh/tucker-collection-key.pem
#   TC_SSH_HOST  ubuntu@3.20.122.21
#   TC_APP_DIR   tucker-collection   (the app's folder on the server)

set -euo pipefail

SSH_KEY="${TC_SSH_KEY:-$HOME/.ssh/tucker-collection-key.pem}"
SSH_HOST="${TC_SSH_HOST:-ubuntu@3.20.122.21}"
APP_DIR="${TC_APP_DIR:-tucker-collection}"

ART_TABLES="series characters art_pieces art_piece_images art_piece_character site_pages"
PHOTOS_DIR="art-pieces"

cd "$(dirname "$0")/.."

work_dir="$(mktemp -d)"
trap 'rm -rf "$work_dir"' EXIT

remote() {
    ssh -n -i "$SSH_KEY" -o ConnectTimeout=10 "$SSH_HOST" \
        "cd $APP_DIR && docker compose -f compose.prod.yaml $1"
}

local_psql() {
    docker compose exec -T pgsql \
        sh -c 'psql -v ON_ERROR_STOP=1 -q -U "$POSTGRES_USER" -d "$POSTGRES_DB" "$@"' psql "$@"
}

echo "Checking the local app is running..."
if ! docker compose exec -T pgsql true </dev/null 2>/dev/null; then
    echo "Local Postgres isn't running. Start Sail first: ./vendor/bin/sail up -d" >&2
    exit 1
fi

# 1. Download straight from the server (nothing is left behind there).
echo "Downloading the art data from the live site..."
table_args=""
for table in $ART_TABLES; do
    table_args="$table_args -t $table"
done
remote "exec -T pgsql sh -c 'pg_dump -U \"\$POSTGRES_USER\" -d \"\$POSTGRES_DB\" --data-only $table_args'" \
    > "$work_dir/art-data.sql"

echo "Downloading the photos (this can take a few minutes)..."
remote "exec -T app tar czf - -C /app/storage/app/public $PHOTOS_DIR" \
    > "$work_dir/art-images.tgz"

# 2. Check the downloads before touching anything local.
if ! grep -q "^COPY public.art_pieces " "$work_dir/art-data.sql"; then
    echo "The art data download looks wrong (no pieces table). Nothing was changed." >&2
    exit 1
fi
if tar tzf "$work_dir/art-images.tgz" | grep -Ev "^$PHOTOS_DIR(/|$)" | grep -q .; then
    echo "The photo download has files outside $PHOTOS_DIR/. Nothing was changed." >&2
    exit 1
fi

piece_count="$(awk '/^COPY public.art_pieces /{on=1; next} /^\\\./{on=0} on' "$work_dir/art-data.sql" | wc -l | tr -d ' ')"
photo_count="$(tar tzf "$work_dir/art-images.tgz" | grep -cv '/$' || true)"
echo "Live site: $piece_count pieces, $photo_count photo files."

# 3. Confirm, since this replaces the local art.
if [[ "${1:-}" != "--yes" ]]; then
    echo
    echo "This replaces ALL local art and the About page with the live site's. Local orders"
    echo "lose their items too (they point at the old pieces). A backup is made first."
    answer=""
    read -r -p "Continue? [y/N] " answer || true
    if [[ ! "$answer" =~ ^[Yy]$ ]]; then
        echo "Stopped. Nothing was changed."
        exit 0
    fi
fi

# 4. Back up the local database.
backup_dir="storage/app/private/backups"
mkdir -p "$backup_dir"
backup_file="$backup_dir/local-before-pull-$(date +%Y%m%d-%H%M%S).sql"
docker compose exec -T pgsql sh -c 'pg_dump -U "$POSTGRES_USER" -d "$POSTGRES_DB"' </dev/null > "$backup_file"
echo "Local backup: $backup_file"

# 5. Replace the local art in one transaction: if anything fails, nothing changes.
echo "Importing the art data..."
{
    echo "SET client_min_messages = warning;"
    echo "TRUNCATE ${ART_TABLES// /, } RESTART IDENTITY CASCADE;"
    cat "$work_dir/art-data.sql"
} | local_psql -1 >/dev/null

# 6. Replace the local photos.
echo "Unpacking the photos..."
mkdir -p "$work_dir/photos"
tar xzf "$work_dir/art-images.tgz" -C "$work_dir/photos"
rm -rf "storage/app/public/$PHOTOS_DIR"
mv "$work_dir/photos/$PHOTOS_DIR" "storage/app/public/$PHOTOS_DIR"

echo
echo "Done. Local now has:"
local_psql -tA -c "SELECT
    (SELECT count(*) FROM art_pieces) || ' pieces, ' ||
    (SELECT count(*) FROM art_piece_images) || ' photos, ' ||
    (SELECT count(*) FROM series) || ' series, ' ||
    (SELECT count(*) FROM characters) || ' characters, ' ||
    (SELECT count(*) FROM site_pages) || ' site pages';" </dev/null | sed 's/^/  /'
