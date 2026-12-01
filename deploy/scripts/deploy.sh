#!/usr/bin/env bash
# =============================================================================
# OMS — deploy a new version (run as the `oms` user on the server)
#
#   bash /var/www/oms/deploy/scripts/deploy.sh               # normal release
#   bash /var/www/oms/deploy/scripts/deploy.sh --first-run   # first install
#
# Steps: backup → maintenance mode → pull → composer → migrate → caches →
#        reload PHP-FPM → up → smoke test. Any failure stops the script and
#        leaves the site in maintenance mode with the error shown.
# =============================================================================
set -euo pipefail

APP_DIR=/var/www/oms
BACKEND="$APP_DIR/backend"
BRANCH="${OMS_BRANCH:-main}"
FIRST_RUN=false
[ "${1:-}" = "--first-run" ] && FIRST_RUN=true

cd "$BACKEND"
log() { printf '\n\033[1;32m==> %s\033[0m\n' "$*"; }

if [ ! -f .env ]; then
  echo "backend/.env is missing — copy .env.production.example and fill it in first." >&2
  exit 1
fi

if [ "$FIRST_RUN" = false ]; then
  log "Safety backup before deploying"
  php artisan backup:run --only-db
  log "Maintenance mode"
  php artisan down --retry=30 --refresh=15
fi

log "Update code ($BRANCH)"
git -C "$APP_DIR" fetch --prune origin
git -C "$APP_DIR" checkout "$BRANCH"
git -C "$APP_DIR" reset --hard "origin/$BRANCH"

log "PHP dependencies (production)"
composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction

if [ "$FIRST_RUN" = true ]; then
  grep -q '^APP_KEY=base64' .env || php artisan key:generate --force
  php artisan storage:link
fi

log "Database migrations"
php artisan migrate --force

if [ "$FIRST_RUN" = true ]; then
  log "Platform data (plans, permissions, first super admin — no demo data)"
  php artisan db:seed --class=PlatformSeeder --force
fi

log "Caches"
php artisan optimize:clear
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan event:cache
php artisan filament:optimize
php artisan filament:assets

log "Permissions"
chmod -R ug+rwX storage bootstrap/cache

log "Reload PHP-FPM (clears OPcache)"
sudo /usr/bin/systemctl reload php8.3-fpm

php artisan up

log "Smoke test"
php artisan oms:smoke-test --url="$(grep '^APP_URL=' .env | cut -d= -f2- | tr -d '\"')"

log "Deployed $(git -C "$APP_DIR" rev-parse --short HEAD)"
