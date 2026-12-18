#!/usr/bin/env bash
# Runs on the server as "movo", after GitHub Actions has rsynced the tested code and built assets
# into /var/www/movo. Migrations must stay backward-compatible: the data is real.
set -euo pipefail
cd /var/www/movo/backend

# The app's .env is made once by provision.sh; if it is missing, something is badly wrong.
[ -f .env ] || { echo "No .env in $(pwd): run deploy/provision.sh first"; exit 1; }

php artisan down --retry=15 || true   # first deploy: nothing is up yet
composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader --no-progress
php artisan migrate --force
php artisan movo:sync-permissions
php artisan optimize
# If any step above fails the site stays in maintenance mode (503) rather than run half-deployed code
# against a half-migrated database; the red CI run says which step. Fix, push again.
php artisan up
echo "Deployed $(date -u +%FT%TZ)"
