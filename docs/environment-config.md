# Environment Configuration Guide

All settings live in `backend/.env` (never committed). Production template: `backend/.env.production.example`. After any change on the server run `php artisan config:cache`; `deploy.sh` does this for you.

## Application
| Variable | Production value | Notes |
|---|---|---|
| `APP_ENV` | `production` | Enables production behaviour (strict password policy, no demo seeding) |
| `APP_DEBUG` | `false` | **Must** be false: debug pages leak secrets |
| `APP_KEY` | generated | `php artisan key:generate` (done by `deploy.sh --first-run`). Changing it logs everyone out and breaks encrypted sessions |
| `APP_URL` | `https://oms.sdcreativetech.com` | Used in links, emails and the smoke test |
| `APP_TIMEZONE` | `UTC` | Storage is always UTC; screens use the platform / business timezone |

## OMS-specific
| Variable | Default | Purpose |
|---|---|---|
| `OMS_DEMO_MODE` | `false` | `true` shows the DEMO badge and allows demo seeding (local only) |
| `OMS_FORCE_HTTPS` | `false` | `true` in production: all generated URLs use https |
| `OMS_ADMIN_ALLOWED_IPS` | empty | Optional comma-separated IPs / CIDRs allowed to open `/admin` (others get 404) |
| `OMS_MYSQL_BIN_PATH` | empty | Folder containing the `mysql` client (restore test). Linux: `/usr/bin` |
| `OMS_RESTORE_CHECK_DATABASE` | `oms_restore_check` | Scratch database for restore tests; never the live DB |

## Database
`DB_CONNECTION=mysql`, `DB_HOST=127.0.0.1`, `DB_PORT=3306`, `DB_DATABASE=oms`, `DB_USERNAME=oms`, `DB_PASSWORD` (from `/root/oms-credentials.txt`).
`DB_DUMP_BINARY_PATH` — folder containing `mysqldump` (Linux: `/usr/bin`).

## Sessions, cache, queue
| Variable | Value | Why |
|---|---|---|
| `SESSION_DRIVER` / `CACHE_STORE` / `QUEUE_CONNECTION` | `database` | No Redis needed on a single VPS |
| `SESSION_SECURE_COOKIE` | `true` | Cookies only over HTTPS |
| `SESSION_ENCRYPT` | `true` | Session payload encrypted at rest |
| `SESSION_LIFETIME` | `120` | Portal idle timeout (minutes) |

App (API) tokens are separate: employees 30 days, guests until the end of the day; expired tokens are pruned daily.

## Logging
`LOG_CHANNEL=daily`, `LOG_DAILY_DAYS=14`, `LOG_LEVEL=warning`. Every log line carries `request_id` (also returned to clients in the `X-Request-Id` header), and in portal/API requests also `tenant_id` and `user_id`. Errors appear on **Super Admin → System health**.

## Mail
`MAIL_MAILER=smtp`, `MAIL_HOST`, `MAIL_PORT=587`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_SCHEME=tls`, `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME`. Used for backup alerts and platform-admin password resets.

## Backups
See [backup-and-recovery.md](backup-and-recovery.md).
| Variable | Notes |
|---|---|
| `BACKUP_DISKS` | `backups` or `backups,backups_offsite` |
| `BACKUP_LOCAL_PATH` | `/var/backups/oms` (owned by `oms`) |
| `BACKUP_ARCHIVE_PASSWORD` | **Required.** AES-256 archive password; keep it in a password manager |
| `BACKUP_NOTIFY_EMAIL` | Receives backup failure / health alerts |
| `BACKUP_S3_KEY`, `_SECRET`, `_REGION`, `_BUCKET`, `_ENDPOINT`, `_PATH_STYLE` | Off-site S3-compatible storage |

## First Super Admin
`SEED_SUPER_ADMIN_EMAIL`, `SEED_SUPER_ADMIN_PASSWORD` — used once by `PlatformSeeder` (first deploy). Remove the password afterwards. The seeder refuses to run in production without it.

## Android build-time settings (not in .env)
| Setting | How |
|---|---|
| API URL | `flutter build apk --dart-define=API_BASE_URL=https://oms.sdcreativetech.com/api/v1` |
| Release signing | `mobile/android/key.properties` (created by `create-release-key.ps1`, git-ignored) |
| Allow HTTP to the office dev server | `OMS_ALLOW_LAN_HTTP=1` environment variable at build time (development builds only) |

## Local development (this PC)
`OMS_DEMO_MODE=true`, `APP_DEBUG=true`, MySQL on port 3307, server on port 8088 (`start-dev.bat`), `DB_DUMP_BINARY_PATH` / `OMS_MYSQL_BIN_PATH` = `C:/Program Files/MySQL/MySQL Server 8.4/bin`.
