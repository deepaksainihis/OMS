# Deployment Guide

**Quick start:** [go-live-commands.md](go-live-commands.md) lists the exact commands.

Two supported targets:
- **A. Shared hosting (cPanel)**: the **live target**: `https://oms.sdcreativetech.com`, server `45.199.139.16`, cPanel user `sdcreati1`, document root `~/oms.sdcreativetech.com`.
- **B. Own VPS (Ubuntu)**: sections 1–8 below, if the platform later moves to a dedicated server.

## A. Shared hosting (cPanel) — oms.sdcreativetech.com

```
~/oms/releases/<timestamp>/   one folder per release (last 5 kept)  ← code, OUTSIDE the web root
~/oms/current  ->  releases/<ts>                                     ← active release (atomic switch)
~/oms/shared/.env, shared/storage/                                   ← settings + files, survive deploys
~/oms/backups/                                                       ← daily backups
~/oms.sdcreativetech.com/   DOCUMENT ROOT: index.php (front controller), .htaccess, .user.ini, css/js/fonts, storage → shared
```
Only `~/oms` and the document root are touched. The first deploy archives whatever was in the document root to `~/oms/docroot-original-<ts>.tar.gz`, and the cPanel MultiPHP handler lines in `.htaccess` are preserved.

### A1. One-time preparation in the hosting panel
Facts checked on the server (2026-12-02):
- Web server: **LiteSpeed** (reads `.htaccess`), with HTTPS already active.
- **PHP 8.4** CLI and web, with all required extensions.
- Database: **MariaDB 11.4**. Laravel's `mysql` driver is used.
- Tools: composer, git, mysqldump.
- The home directory is `/var/www/<id>`; `~/public_html` is a **different site and is never touched**.
- `crontab` is blocked inside the website container, so the scheduler must be added in the panel.

Steps in the panel:
1. **Databases:** create `sdcreati1_oms` with the user `sdcreati1_oms` *(done)*. For the weekly restore test, also create `sdcreati1_omsrestore` and give the same user ALL privileges on it.
2. **Cron Jobs**, every minute:
   `cd /var/www/c4b803a9-a978-4070-9d93-9ed5b662457d/oms/current/backend && /usr/bin/php artisan schedule:run >> /dev/null 2>&1`
3. **SSL:** already active for `oms.sdcreativetech.com`.

### A2. Package and upload (build PC)
```bash
bash deploy/scripts/package-release.sh            # -> dist/oms-<commit>.tar.gz (committed code only)
ssh sdcreati1@45.199.139.16 'mkdir -p ~/oms/uploads'
scp dist/oms-<commit>.tar.gz deploy/scripts/cpanel-deploy.sh sdcreati1@45.199.139.16:~/oms/uploads/
```

### A3. First deployment (server)
```bash
bash ~/oms/uploads/cpanel-deploy.sh ~/oms/uploads/oms-<commit>.tar.gz --first-run
#   1st time it stops after creating ~/oms/shared/.env from the template:
nano ~/oms/shared/.env       # DB_PASSWORD, MAIL_*, BACKUP_ARCHIVE_PASSWORD, BACKUP_NOTIFY_EMAIL, SEED_SUPER_ADMIN_*
which mysqldump              # put its folder in DB_DUMP_BINARY_PATH and OMS_MYSQL_BIN_PATH if not /usr/bin
bash ~/oms/uploads/cpanel-deploy.sh ~/oms/uploads/oms-<commit>.tar.gz --first-run
```
The script:
- finds PHP 8.3+ (EasyApache `ea-php83` / CloudLinux `alt-php83`; override with `PHP_BIN=`);
- installs Composer packages (it downloads `composer.phar` into `~/oms` if Composer is missing);
- generates the app key, runs migrations, seeds **platform data only**, and builds the caches;
- fills the document root and switches the release atomically;
- **installs the cron line** `* * * * * … artisan schedule:run` (only its own line; elsewhere use cPanel → Cron Jobs);
- runs the smoke test.

Then follow the checklist in section 4 below (change the Super Admin password, platform settings, plans, upload the APK).

### A3b. Android releases: built and published automatically
```powershell
powershell -ExecutionPolicy Bypass -File deploy\scripts\release-apk.ps1                       # next patch version
powershell -ExecutionPolicy Bypass -File deploy\scripts\release-apk.ps1 -VersionName 1.1.0 -Notes "New reports"
```
The script:
1. Bumps the version in `pubspec.yaml`.
2. Builds the APK for `https://oms.sdcreativetech.com`.
3. **Refuses** to continue if the APK is debug-signed, has the wrong package or version code, or allows plain HTTP.
4. Copies it to the server and runs `php artisan oms:publish-apk`, which stores it privately and makes it the active release.
5. Keeps a copy in `dist\` and commits the version bump.

There is no manual upload in *App releases*; the page just lists what was published. If any step fails, the version bump is undone and nothing is published.

### A4. Updates and rollback
```bash
bash ~/oms/uploads/cpanel-deploy.sh ~/oms/uploads/oms-<new-commit>.tar.gz   # backup → maintenance → migrate → switch → smoke test
bash ~/oms/uploads/cpanel-deploy.sh --rollback                              # previous release (database not reversed)
```
Because each release has its own folder, PHP's OPcache picks up new code without restarting PHP-FPM (no root needed).

### A5. Shared-hosting notes
- There is no Nginx rate limit or fail2ban here. Login and API throttling are done by the application (Laravel rate limiters). cPanel's cPHulk protects SSH and cPanel logins.
- Upload and memory limits come from `.user.ini` in the document root. If the host ignores it, set the same values in cPanel → *MultiPHP INI Editor* (upload 110M, post 110M, memory 256M).
- If the site sits behind Cloudflare or another proxy, add its addresses to the trusted proxies in `bootstrap/app.php`, otherwise HTTPS detection can loop.

---

## B. Own VPS (Ubuntu)

Target: **one Ubuntu 24.04 LTS VPS** (2 vCPU, 4 GB RAM, 40–80 GB SSD) running Nginx, PHP 8.3-FPM and MySQL 8, with a domain name such as `oms.sdcreativetech.com`. No Docker, Redis or queue workers are required.

```
Internet ──HTTPS──> Nginx (TLS, rate limit, static files)
                      └─FastCGI─> PHP 8.3-FPM pool "oms" ──> Laravel (backend/)
                                                              ├─ MySQL 8 (localhost only)
                                                              └─ storage/app (invoices, APKs, images)
cron (every minute) ──> php artisan schedule:run  (subscriptions, backups, restore test, cleanup)
```

## 1. Before you start
- A VPS with a public IP and SSH access (root or sudo).
- A domain with an **A record** pointing to the VPS IP (and AAAA for IPv6 if used).
- The Git repository reachable from the server (deploy key or HTTPS token).
- An SMTP account for emails (backup failure alerts, admin password resets).
- Optional: an S3-compatible bucket for off-site backups.

## 2. One-time server setup
```bash
ssh root@your-server
git clone <repo-url> /tmp/oms && cd /tmp/oms
export OMS_DOMAIN=oms.sdcreativetech.com OMS_REPO=<repo-url> OMS_ADMIN_EMAIL=you@example.com
bash deploy/scripts/server-setup.sh
```
The script (`deploy/scripts/server-setup.sh`) installs and configures:

| Component | What is configured |
|---|---|
| Packages | Nginx, PHP 8.3-FPM + extensions (intl, gd, zip, bcmath, mysql…), MySQL 8, Composer, Certbot |
| Security | UFW firewall (SSH, 80, 443 only), fail2ban (SSH + Nginx login floods), unattended security upgrades, MySQL bound to 127.0.0.1 |
| App user | System user `oms` (owns `/var/www/oms`), its own PHP-FPM pool (`deploy/php/oms-fpm-pool.conf`), sudo rights **only** for `systemctl reload php8.3-fpm` |
| Database | `oms` + `oms_restore_check` databases, `oms` user with a random password saved to `/root/oms-credentials.txt` (root-only) |
| Web | Nginx site from `deploy/nginx/oms.conf` (HTTP→HTTPS, HSTS via app, 110 MB uploads, hidden files blocked, `.php` other than index blocked, login rate limit) |
| TLS | Let's Encrypt certificate + automatic renewal (`certbot.timer`) |
| Scheduler | `* * * * * php artisan schedule:run` for the `oms` user |

## 3. Configure the environment
```bash
sudo -u oms cp /var/www/oms/backend/.env.production.example /var/www/oms/backend/.env
sudo -u oms nano /var/www/oms/backend/.env
sudo mkdir -p /var/backups/oms && sudo chown oms:www-data /var/backups/oms
```
Every variable is explained in [environment-config.md](environment-config.md). The **required** ones: `APP_URL`, `DB_PASSWORD`, `MAIL_*`, `BACKUP_ARCHIVE_PASSWORD`, `SEED_SUPER_ADMIN_EMAIL` and `SEED_SUPER_ADMIN_PASSWORD`.

## 4. First deployment
```bash
sudo -u oms bash /var/www/oms/deploy/scripts/deploy.sh --first-run
```
This generates the app key, links storage, runs migrations, seeds **platform data only** (plans, permissions, the first Super Admin — never demo data), builds all caches and runs the smoke test.

Then:
1. Sign in at `https://oms.sdcreativetech.com/admin` with the seeded Super Admin. **Change the password** and remove `SEED_SUPER_ADMIN_PASSWORD` from `.env`.
2. *Platform settings:* set the default grace period, subscription currency and timezone.
3. *Plans:* review prices, limits and features.
4. *App releases:* upload the **signed production APK** (section 7).
5. Register the first business.

## 5. Deploying updates
```bash
sudo -u oms bash /var/www/oms/deploy/scripts/deploy.sh
```
Order of steps: **database backup → maintenance mode → git pull → composer (no dev) → migrations → caches → PHP-FPM reload (clears OPcache) → site up → smoke test.** If any step fails, the script stops and the site stays in maintenance mode, showing the error. Fix it and re-run, or roll back (below).

### Rolling back
```bash
cd /var/www/oms && git log --oneline -5            # find the previous release
sudo -u oms git reset --hard <previous-commit>
sudo -u oms bash deploy/scripts/deploy.sh          # NOTE: deploy.sh pulls origin/main again —
                                                   # for a rollback, run the steps manually or push a revert commit
```
Prefer a **revert commit** on `main` and a normal deploy. Migrations are designed to be additive. If a migration must be undone, restore the pre-deploy backup ([backup-and-recovery.md](backup-and-recovery.md)).

## 6. Verify a deployment
```bash
cd /var/www/oms/backend && php artisan oms:smoke-test --url=https://oms.sdcreativetech.com
```
It checks: database and migrations, scheduler heartbeat, backups and the last restore test, storage, failed jobs, recent errors, production settings (debug off, HTTPS, secure cookies, no demo mode, backup password), PDF and Excel generation, and the live endpoints (portals, API, invalid-login handling, token requirement, security headers, HTTP→HTTPS redirect). The **Super Admin → Platform → System health** page shows the same checks continuously.

## 7. Android app (production)
1. **Create the release key once** (on the build PC, by the owner):
   `powershell -ExecutionPolicy Bypass -File mobile\android\create-release-key.ps1`
   This creates `%USERPROFILE%\.oms\oms-release.jks` and `mobile\android\key.properties` (git-ignored).
   **Back up the .jks file and its password.** Without them, the app can never be updated on installed phones.
2. Increase `version:` in `mobile/pubspec.yaml` (e.g. `1.1.0+5`; the `+N` build number must always increase).
3. Build for the production HTTPS server (HTTPS-only network policy):
   ```bash
   flutter build apk --release --dart-define=API_BASE_URL=https://oms.sdcreativetech.com/api/v1
   ```
4. Super Admin → *App releases* → upload `mobile/build/app/outputs/flutter-apk/app-release.apk` with the same version name/code. Every Business Portal offers it under *Download app*.

> Development builds for a phone on the office Wi-Fi use `OMS_ALLOW_LAN_HTTP=1` (allows plain HTTP only to 192.168.1.71 and the emulator). **Never upload such a build to production.**

## 8. Operations checklist
| When | Task |
|---|---|
| Daily (automatic) | Backup 02:00 IST, clean-up, backup health check (email on problems) |
| Weekly (automatic) | Restore test into `oms_restore_check` (result on System health) |
| Weekly (manual) | Look at *System health* and the *Activity log* |
| Monthly | `apt upgrade` window; `composer audit`; review fail2ban bans |
| Every 3 months | Manual restore drill on a separate machine ([backup-and-recovery.md](backup-and-recovery.md)) |
| Yearly | Rotate the backup archive password and the SMTP / S3 credentials |
