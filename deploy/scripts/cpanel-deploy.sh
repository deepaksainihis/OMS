#!/usr/bin/env bash
# =============================================================================
# OMS — deploy to SHARED HOSTING (cPanel, no root) — oms.sdcreativetech.com
#
# Run on the server as the cPanel user:
#   bash ~/oms/cpanel-deploy.sh ~/oms/uploads/oms-<sha>.tar.gz --first-run
#   bash ~/oms/cpanel-deploy.sh ~/oms/uploads/oms-<sha>.tar.gz
#   bash ~/oms/cpanel-deploy.sh --rollback
#
# The tarball is created on the build PC by deploy/scripts/package-release.sh.
#
# Layout (everything except the document root is OUTSIDE the web root):
#   ~/oms/releases/<timestamp>/backend   one folder per release (last 5 kept)
#   ~/oms/current -> releases/<ts>       active release (atomic switch)
#   ~/oms/shared/.env                    production settings (never in a release)
#   ~/oms/shared/storage/                uploads, invoices, APKs, logs, sessions
#   ~/oms/backups/                       daily backups (spatie/laravel-backup)
#   ~/oms.sdcreativetech.com/            DOCUMENT ROOT: index.php, .htaccess,
#                                        .user.ini, css/js/fonts, storage link
#
# Only ~/oms and the document root are touched. On the first run the original
# document-root contents are archived to ~/oms/docroot-original-<ts>.tar.gz.
# =============================================================================
set -euo pipefail
umask 022   # web server must be able to read static files, whatever the login shell's umask is

APP_HOME="${OMS_HOME:-$HOME/oms}"
DOCROOT="${OMS_DOCROOT:-$HOME/oms.sdcreativetech.com}"
KEEP_RELEASES=5

log()  { printf '\n\033[1;32m==> %s\033[0m\n' "$*"; }
warn() { printf '\033[1;33m!! %s\033[0m\n' "$*"; }
die()  { printf '\033[1;31mXX %s\033[0m\n' "$*" >&2; exit 1; }

# --- PHP 8.3+ CLI (cPanel EasyApache / CloudLinux alt-php / default) ----------
find_php() {
  local c
  for c in "${PHP_BIN:-}" /opt/cpanel/ea-php84/root/usr/bin/php /opt/cpanel/ea-php83/root/usr/bin/php \
           /opt/alt/php84/usr/bin/php /opt/alt/php83/usr/bin/php "$(command -v php || true)"; do
    [ -n "$c" ] && [ -x "$c" ] || continue
    if "$c" -r 'exit(PHP_VERSION_ID >= 80300 ? 0 : 1);' 2>/dev/null; then echo "$c"; return 0; fi
  done
  return 1
}
PHP="$(find_php)" || die "PHP 8.3+ CLI not found. Set PHP_BIN=/path/to/php83 or select PHP 8.3 in cPanel → MultiPHP Manager."
artisan() { "$PHP" artisan "$@"; }

mkdir -p "$APP_HOME"/{releases,shared,backups,uploads}

# --- Rollback -----------------------------------------------------------------
if [ "${1:-}" = "--rollback" ]; then
  cur="$(readlink -f "$APP_HOME/current")"
  prev="$(ls -1d "$APP_HOME"/releases/*/ | sed 's#/$##' | grep -vx "$cur" | sort | tail -1)"
  [ -n "$prev" ] || die "No previous release to roll back to."
  log "Rolling back to $(basename "$prev")"
  ln -sfn "$prev" "$APP_HOME/current.tmp" && mv -Tf "$APP_HOME/current.tmp" "$APP_HOME/current"
  cp -a "$prev/backend/public/." "$DOCROOT/" 2>/dev/null || true
  cp "$prev/deploy/cpanel/index.php" "$DOCROOT/index.php"
  (cd "$APP_HOME/current/backend" && artisan up || true)
  warn "Code rolled back. Database migrations were NOT reversed — restore the pre-deploy backup if needed."
  exit 0
fi

TARBALL="${1:-}"; FIRST_RUN=false
[ "${2:-}" = "--first-run" ] && FIRST_RUN=true
[ -f "$TARBALL" ] || die "Usage: cpanel-deploy.sh <release.tar.gz> [--first-run] | --rollback"
[ -d "$DOCROOT" ] || die "Document root $DOCROOT not found (create the subdomain in cPanel first)."
log "PHP: $PHP ($("$PHP" -r 'echo PHP_VERSION;'))"

# --- Shared .env ----------------------------------------------------------------
if [ ! -f "$APP_HOME/shared/.env" ]; then
  tar -xzf "$TARBALL" -C "$APP_HOME/shared" backend/.env.production.example
  sed "s#__HOME__#$HOME#g" "$APP_HOME/shared/backend/.env.production.example" > "$APP_HOME/shared/.env"
  rm -rf "$APP_HOME/shared/backend"
  chmod 600 "$APP_HOME/shared/.env"
  warn "Created $APP_HOME/shared/.env from the template — fill it in (DB, mail, backup password, super admin)."
fi
chmod 600 "$APP_HOME/shared/.env"
env_value() { grep "^$1=" "$APP_HOME/shared/.env" | head -1 | cut -d= -f2- | sed 's/[[:space:]]*#.*//' | tr -d '"'; }

# --- Unpack the release -----------------------------------------------------------
TS="$(date +%Y%m%d%H%M%S)"
REL="$APP_HOME/releases/$TS"
log "Unpacking release $TS"
mkdir -p "$REL"
tar -xzf "$TARBALL" -C "$REL"
cd "$REL/backend"

# Shared storage (seeded from the release skeleton the first time)
if [ ! -d "$APP_HOME/shared/storage" ]; then cp -a storage "$APP_HOME/shared/storage"; fi
mkdir -p "$APP_HOME/shared/storage"/{app/public,app/private,framework/{cache/data,sessions,views},logs}
rm -rf storage && ln -s "$APP_HOME/shared/storage" storage
ln -s "$APP_HOME/shared/.env" .env
chmod -R u+rwX "$APP_HOME/shared/storage" bootstrap/cache

# --- Composer -------------------------------------------------------------------------
log "PHP dependencies (production)"
if command -v composer >/dev/null 2>&1; then COMPOSER=(composer)
else
  [ -f "$APP_HOME/composer.phar" ] || curl -fsSL https://getcomposer.org/download/latest-stable/composer.phar -o "$APP_HOME/composer.phar"
  COMPOSER=("$PHP" "$APP_HOME/composer.phar")
fi
COMPOSER_MEMORY_LIMIT=-1 "${COMPOSER[@]}" install --no-dev --prefer-dist --optimize-autoloader --no-interaction --no-progress

# Required settings — stop BEFORE touching the database or the live site.
missing=()
for v in APP_URL DB_DATABASE DB_USERNAME DB_PASSWORD BACKUP_ARCHIVE_PASSWORD; do [ -n "$(env_value "$v")" ] || missing+=("$v"); done
[ "$FIRST_RUN" = true ] && for v in SEED_SUPER_ADMIN_EMAIL SEED_SUPER_ADMIN_PASSWORD; do [ -n "$(env_value "$v")" ] || missing+=("$v"); done
if [ ${#missing[@]} -gt 0 ]; then
  rm -rf "$REL"
  die "Release unpacked and dependencies installed OK, but $APP_HOME/shared/.env is missing: ${missing[*]}. Fill them in and run again (nothing live was changed)."
fi
artisan db:show --counts >/dev/null 2>&1 || artisan db:show >/dev/null || die "Cannot connect to the database with the .env settings (nothing live was changed)."

# --- Maintenance + safety backup (using the OLD release) --------------------------------
if [ "$FIRST_RUN" = false ] && [ -d "$APP_HOME/current/backend" ]; then
  log "Safety backup + maintenance mode"
  (cd "$APP_HOME/current/backend" && artisan backup:run --only-db --disable-notifications)
  (cd "$APP_HOME/current/backend" && artisan down --retry=30 --refresh=15)
fi

if [ "$FIRST_RUN" = true ]; then
  grep -q '^APP_KEY=base64' "$APP_HOME/shared/.env" || artisan key:generate --force
fi

log "Database migrations"
artisan migrate --force

if [ "$FIRST_RUN" = true ]; then
  log "Platform data (plans, permissions, first super admin — no demo data)"
  artisan db:seed --class=PlatformSeeder --force
fi

log "Caches"
artisan optimize:clear
artisan config:cache
artisan route:cache
artisan view:cache
artisan event:cache
artisan filament:optimize
artisan filament:assets

# --- Document root ------------------------------------------------------------------------
log "Document root: $DOCROOT"
if [ "$FIRST_RUN" = true ] && [ -n "$(ls -A "$DOCROOT")" ] && [ ! -f "$DOCROOT/.oms-docroot" ]; then
  tar -czf "$APP_HOME/docroot-original-$TS.tar.gz" -C "$DOCROOT" .
  warn "Original document-root contents archived to $APP_HOME/docroot-original-$TS.tar.gz"
fi
# Keep cPanel's MultiPHP handler block, if present, so the site stays on the selected PHP version.
HANDLER=""
if [ -f "$DOCROOT/.htaccess" ]; then
  HANDLER="$(sed -n '/# php -- BEGIN cPanel-generated handler/,/# php -- END cPanel-generated handler/p' "$DOCROOT/.htaccess")"
fi
for d in css js fonts; do
  rm -rf "$DOCROOT/$d.new"
  [ -d "public/$d" ] && cp -a "public/$d" "$DOCROOT/$d.new"
done
for d in css js fonts; do
  if [ -d "$DOCROOT/$d.new" ]; then rm -rf "$DOCROOT/$d.old"; [ -d "$DOCROOT/$d" ] && mv "$DOCROOT/$d" "$DOCROOT/$d.old"; mv "$DOCROOT/$d.new" "$DOCROOT/$d"; rm -rf "$DOCROOT/$d.old"; fi
done
cp public/favicon.ico public/robots.txt "$DOCROOT/"
cp "$REL/deploy/cpanel/user.ini" "$DOCROOT/.user.ini"
{ cat "$REL/deploy/cpanel/htaccess"; [ -n "$HANDLER" ] && printf '\n%s\n' "$HANDLER"; } > "$DOCROOT/.htaccess.new"
mv -f "$DOCROOT/.htaccess.new" "$DOCROOT/.htaccess"
ln -sfn "$APP_HOME/shared/storage/app/public" "$DOCROOT/storage"
touch "$DOCROOT/.oms-docroot"
# Static files readable by the web server (dirs 755, files 644); uploaded public images too.
find "$DOCROOT" -path "$DOCROOT/storage" -prune -o -type d -exec chmod 755 {} + -o -type f -exec chmod 644 {} +
find "$APP_HOME/shared/storage/app/public" -type d -exec chmod 755 {} + -o -type f -exec chmod 644 {} +

# --- Switch release (atomic) ------------------------------------------------------------------
log "Activating release $TS"
ln -sfn "$REL" "$APP_HOME/current.tmp" && mv -Tf "$APP_HOME/current.tmp" "$APP_HOME/current"
cp "$REL/deploy/cpanel/index.php" "$DOCROOT/index.php.new" && mv -f "$DOCROOT/index.php.new" "$DOCROOT/index.php"
cp "$REL/deploy/scripts/cpanel-deploy.sh" "$APP_HOME/cpanel-deploy.sh" && chmod 700 "$APP_HOME/cpanel-deploy.sh"   # keep the runner up to date
chmod 644 "$DOCROOT/index.php" "$DOCROOT/.htaccess" "$DOCROOT/.user.ini"

# --- Scheduler (cron) — only our own line is added/replaced -------------------------------------
CRON_LINE="* * * * * cd $APP_HOME/current/backend && $PHP artisan schedule:run >> /dev/null 2>&1"
if command -v crontab >/dev/null 2>&1 && \
   { crontab -l 2>/dev/null | grep -v 'oms/current/backend && .* artisan schedule:run' || true; echo "$CRON_LINE"; } | crontab - 2>/dev/null; then
  log "Cron installed: $CRON_LINE"
else
  warn "crontab is not available here — add this in the hosting panel → Cron Jobs (every minute):"
  warn "  $CRON_LINE"
fi

(cd "$APP_HOME/current/backend" && artisan up)

# --- Old releases ---------------------------------------------------------------------------------
ls -1d "$APP_HOME"/releases/*/ | sort | head -n -$KEEP_RELEASES | xargs -r rm -rf

log "Smoke test"
APP_URL="$(grep '^APP_URL=' "$APP_HOME/shared/.env" | cut -d= -f2- | tr -d '"' | sed 's/[[:space:]]*#.*//')"
(cd "$APP_HOME/current/backend" && artisan oms:smoke-test --url="$APP_URL") || warn "Smoke test reported problems — see above (a missing scheduler heartbeat / backup is normal right after the first install)."

log "Deployed release $TS"
