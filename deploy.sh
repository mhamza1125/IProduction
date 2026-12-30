#!/usr/bin/env bash
# One-command deploy on the server: run from the app folder (a git clone of this repository).
#   bash deploy.sh                # deploys the branch the folder is on (claude/palls for Palls)
#   bash deploy.sh claude/palls   # or name the branch
# Pulls the latest code, installs PHP packages, takes a backup, migrates and rebuilds caches,
# with the site in maintenance mode meanwhile. Never seeds data or wipes the database.
set -euo pipefail

# Everything runs inside main(), so bash reads the whole script before the git pull below
# can replace this file with a newer version.
main() {

    BRANCH="${1:-$(git rev-parse --abbrev-ref HEAD)}"
    PHP="${PHP_BIN:-php}"
    COMPOSER="${COMPOSER_BIN:-composer}"

    cd "$(dirname "$0")"
    echo "Deploying $BRANCH in $(pwd)"

    git fetch --quiet origin "$BRANCH"
    git checkout --quiet "$BRANCH"
    git merge --ff-only --quiet "origin/$BRANCH"
    echo "Code: $(git log -1 --oneline)"

    # --no-scripts: shared hosting disables proc_open, which Composer needs to run artisan;
    # package discovery is run directly instead.
    $COMPOSER install --no-dev --optimize-autoloader --no-interaction --no-progress --no-scripts
    $PHP artisan package:discover --ansi

    # Front-end assets: built here if Node is available, otherwise upload public/build yourself
    # (npm run build on your computer) or use the GitHub "Deploy Palls" workflow, which builds them.
    if command -v npm >/dev/null 2>&1; then
        npm ci --no-audit --no-fund && npm run build
    else
        echo "Note: npm is not available here; public/build was not rebuilt."
    fi

    $PHP artisan down --retry=15 || true
    trap '$PHP artisan up' EXIT
    $PHP artisan db:backup
    $PHP artisan migrate --force
    $PHP artisan permissions:sync
    $PHP artisan optimize:clear
    $PHP artisan optimize

    echo "Done: $(git log -1 --oneline)"
}

main "$@"
