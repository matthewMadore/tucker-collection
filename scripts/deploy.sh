#!/usr/bin/env bash
#
# Rebuild and restart the live app from the code already pulled. Runs on the
# server, as the ubuntu user, from the app folder.
#
# GitHub Actions runs it after CI passes on main (the deploy job in
# .github/workflows/tests.yml), through AWS Systems Manager, so no SSH is
# needed. The job pulls the new code first, then starts this script, so the
# script never changes underneath itself while it runs.
#
# By hand, on the server: cd ~/tucker-collection && git pull --ff-only && ./scripts/deploy.sh

set -euo pipefail

main() {
    cd "$(dirname "$0")/.."
    local compose=(docker compose -f compose.prod.yaml)

    echo "Deploying $(git log -1 --format='%h %s')"

    "${compose[@]}" up -d --build

    # Each is safe to run on every deploy: only new migrations run, and only
    # missing photo copies are made.
    "${compose[@]}" exec -T app php artisan migrate --force
    # Cache config, routes, events and views (Laravel's deployment advice):
    # requests skip reading them again. The config is read from .env now,
    # so after editing .env, run this script again (a restart isn't enough).
    "${compose[@]}" exec -T app php artisan optimize
    "${compose[@]}" exec -T app php artisan app:make-photo-sizes

    # The analytics worker reads the store's tables, so restart it once the
    # store's migrations above are in (it migrates its own schema itself).
    "${compose[@]}" restart analytics

    # Old images pile up with every build; they only take disk space.
    docker image prune -f > /dev/null

    echo "Deployed."
}

# Everything runs from main(), so bash has read the whole script before it
# starts, even if the file changes on disk mid-deploy.
main "$@"
