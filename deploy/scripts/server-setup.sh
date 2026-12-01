#!/usr/bin/env bash
# =============================================================================
# OMS — one-time server setup for Ubuntu 24.04 LTS (2 vCPU / 4 GB / 40–80 GB)
#
# Usage (as root, on a fresh VPS):
#   export OMS_DOMAIN=oms.sdcreativetech.com
#   export OMS_REPO=git@github.com:your-org/oms.git      # or https URL
#   export OMS_ADMIN_EMAIL=you@example.com               # Let's Encrypt notices
#   bash server-setup.sh
#
# Installs: Nginx, PHP 8.3-FPM (+ extensions), MySQL 8, Composer, Certbot,
# UFW firewall, fail2ban, unattended security upgrades. Creates the `oms`
# system user, the database + user (random password), the app directory,
# the cron entry and the TLS certificate. Safe to re-run.
# =============================================================================
set -euo pipefail

: "${OMS_DOMAIN:?Set OMS_DOMAIN}"
: "${OMS_REPO:?Set OMS_REPO}"
: "${OMS_ADMIN_EMAIL:?Set OMS_ADMIN_EMAIL}"
APP_DIR=/var/www/oms
DB_NAME=oms
DB_USER=oms
CRED_FILE=/root/oms-credentials.txt

log() { printf '\n\033[1;32m==> %s\033[0m\n' "$*"; }

log "System packages"
export DEBIAN_FRONTEND=noninteractive
apt-get update -y
apt-get install -y software-properties-common ca-certificates curl unzip git acl ufw fail2ban unattended-upgrades \
  nginx mysql-server certbot python3-certbot-nginx
# PHP 8.3 is the Ubuntu 24.04 default
apt-get install -y php8.3-fpm php8.3-cli php8.3-mysql php8.3-mbstring php8.3-xml php8.3-curl php8.3-zip \
  php8.3-gd php8.3-intl php8.3-bcmath php8.3-opcache
dpkg-reconfigure -f noninteractive unattended-upgrades

if ! command -v composer >/dev/null; then
  log "Composer"
  curl -sS https://getcomposer.org/installer | php -- --install-dir=/usr/local/bin --filename=composer
fi

log "Firewall (SSH, HTTP, HTTPS only) + fail2ban"
ufw allow OpenSSH
ufw allow 'Nginx Full'
ufw --force enable
systemctl enable --now fail2ban

log "App user and directory"
id oms >/dev/null 2>&1 || useradd --system --create-home --shell /bin/bash --groups www-data oms
# The deploy script may reload PHP-FPM (and nothing else) as root.
echo 'oms ALL=(root) NOPASSWD: /usr/bin/systemctl reload php8.3-fpm' > /etc/sudoers.d/oms
chmod 440 /etc/sudoers.d/oms
mkdir -p "$APP_DIR" /var/www/letsencrypt /var/log/php
chown -R oms:www-data "$APP_DIR"
chown oms:www-data /var/log/php

log "MySQL database and user"
if [ ! -f "$CRED_FILE" ]; then
  DB_PASS=$(openssl rand -base64 24 | tr -d '/+=' | cut -c1-28)
  mysql <<SQL
CREATE DATABASE IF NOT EXISTS ${DB_NAME} CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE DATABASE IF NOT EXISTS ${DB_NAME}_restore_check CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS '${DB_USER}'@'localhost' IDENTIFIED BY '${DB_PASS}';
GRANT ALL PRIVILEGES ON ${DB_NAME}.* TO '${DB_USER}'@'localhost';
GRANT ALL PRIVILEGES ON ${DB_NAME}_restore_check.* TO '${DB_USER}'@'localhost';
GRANT PROCESS ON *.* TO '${DB_USER}'@'localhost';  -- needed by mysqldump --single-transaction
FLUSH PRIVILEGES;
SQL
  umask 077
  printf 'DB_DATABASE=%s\nDB_USERNAME=%s\nDB_PASSWORD=%s\n' "$DB_NAME" "$DB_USER" "$DB_PASS" > "$CRED_FILE"
  echo "Database credentials saved to $CRED_FILE (root-only). Put them in backend/.env."
fi
# MySQL: UTC, utf8mb4, only local connections
cat > /etc/mysql/mysql.conf.d/oms.cnf <<'CNF'
[mysqld]
bind-address = 127.0.0.1
default-time-zone = '+00:00'
character-set-server = utf8mb4
collation-server = utf8mb4_unicode_ci
innodb_buffer_pool_size = 1G
CNF
systemctl restart mysql

log "Code checkout"
if [ ! -d "$APP_DIR/.git" ]; then
  sudo -u oms git clone "$OMS_REPO" "$APP_DIR"
fi

log "PHP-FPM pool"
cp "$APP_DIR/deploy/php/oms-fpm-pool.conf" /etc/php/8.3/fpm/pool.d/oms.conf
systemctl restart php8.3-fpm

log "Nginx site (HTTP first, for the certificate challenge)"
sed "s/oms.sdcreativetech.com/${OMS_DOMAIN}/g" "$APP_DIR/deploy/nginx/oms.conf" > /etc/nginx/sites-available/oms
ln -sf /etc/nginx/sites-available/oms /etc/nginx/sites-enabled/oms
rm -f /etc/nginx/sites-enabled/default
if [ ! -d "/etc/letsencrypt/live/${OMS_DOMAIN}" ]; then
  # Temporarily serve only port 80 so certbot can validate the domain
  systemctl stop nginx
  certbot certonly --standalone -d "$OMS_DOMAIN" -m "$OMS_ADMIN_EMAIL" --agree-tos --no-eff-email -n
fi
nginx -t && systemctl restart nginx
systemctl enable --now certbot.timer   # automatic renewal

log "Scheduler (cron) — runs subscriptions, backups, restore tests, cleanup"
CRON_LINE="* * * * * cd ${APP_DIR}/backend && php artisan schedule:run >> /dev/null 2>&1"
( crontab -u oms -l 2>/dev/null | grep -v 'artisan schedule:run' ; echo "$CRON_LINE" ) | crontab -u oms -

log "fail2ban jail for Nginx login floods"
cat > /etc/fail2ban/jail.d/oms.conf <<'JAIL'
[nginx-limit-req]
enabled  = true
port     = http,https
logpath  = /var/log/nginx/oms.error.log
maxretry = 10
findtime = 600
bantime  = 3600
JAIL
systemctl restart fail2ban

log "Done. Next steps:"
cat <<NEXT
  1. sudo -u oms cp ${APP_DIR}/backend/.env.production.example ${APP_DIR}/backend/.env
     and fill it in (DB credentials from ${CRED_FILE}, APP_URL=https://${OMS_DOMAIN}, mail, backup password).
  2. sudo -u oms bash ${APP_DIR}/deploy/scripts/deploy.sh --first-run
  3. php artisan oms:smoke-test --url=https://${OMS_DOMAIN}
NEXT
