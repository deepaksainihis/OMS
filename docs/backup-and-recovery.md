# Backup & Recovery

## What is backed up
| Item | How |
|---|---|
| MySQL database `oms` (all businesses, orders, ledger, subscriptions, logs) | `mysqldump --single-transaction` (consistent snapshot, **no table locks** — orders keep flowing), gzip |
| `backend/storage/app` — invoices, APKs, product images | Files in the archive |
| `backend/.env` | In the archive, so the archive **must be encrypted** |
| Application code | **Not** backed up — it is in Git |

Tool: `spatie/laravel-backup`. One ZIP per run, **AES-256 encrypted** with `BACKUP_ARCHIVE_PASSWORD`, and verified after creation.

## Where backups go
- `BACKUP_LOCAL_PATH` (default `/var/backups/oms`) on the VPS — outside the web root and outside the backed-up folder.
- Optional **off-site** copy: set the `BACKUP_S3_*` variables and `BACKUP_DISKS=backups,backups_offsite`. Strongly recommended: a lost VPS also loses its local backups.

## Schedule (automatic, server cron)
| Time (IST) | Job |
|---|---|
| 01:30 | `backup:clean` — retention: all for 7 days, daily for 16 days, weekly for 8 weeks, monthly for 4 months, yearly for 2 years (max 5 GB) |
| 02:00 | `backup:run` |
| 08:00 | `backup:monitor` — **emails** `BACKUP_NOTIFY_EMAIL` if the newest backup is older than 1 day or storage exceeds 5 GB |
| Mon 03:00 | `oms:backup-verify-restore` — automatic restore test (Sunday 21:30 UTC) |

(Server schedule is defined in UTC in `backend/routes/console.php`; IST = UTC + 5:30.) Extracting AES-encrypted archives on Linux needs `7z` (`apt install p7zip-full`).

Plus: `deploy.sh` makes a database backup before every deployment.

## Automatic restore test
```bash
php artisan oms:backup-verify-restore            # compare tables exist and are populated
php artisan oms:backup-verify-restore --strict   # exact row counts (right after a backup)
php artisan oms:backup-verify-restore --keep     # keep the restored scratch DB for inspection
```
It decrypts the newest archive, imports the dump into the **separate** database `oms_restore_check`, compares every table with live data, checks the stored files are present, and records the result on **Super Admin → System health**. It refuses to run against the live database.

*Verified during Stage 3 on the development machine: a 32 MB backup restored with all 38 tables matching exactly.*

## Manual restore (disaster recovery)
Use this when the database is damaged, data was deleted by mistake, or the server is lost.

### A. Restore on the same server
```bash
cd /var/www/oms/backend
php artisan down
# 1. Pick the backup
ls -lt /var/backups/oms/OMS/
# 2. Extract (asks for BACKUP_ARCHIVE_PASSWORD)
mkdir -p /tmp/oms-restore && cd /tmp/oms-restore
7z x /var/backups/oms/OMS/2026-12-01-20-30-00.zip        # or: unzip -P '<password>' <file>
# 3. Safety copy of the CURRENT state first
mysqldump --single-transaction -u oms -p oms | gzip > /tmp/oms-before-restore.sql.gz
# 4. Restore the database
gunzip -c db-dumps/mysql-oms.sql.gz | mysql -u oms -p oms
# 5. Restore files (invoices, APKs, images)
rsync -a storage/app/ /var/www/oms/backend/storage/app/
chown -R oms:www-data /var/www/oms/backend/storage/app
# 6. Bring the site back
cd /var/www/oms/backend && php artisan optimize:clear && php artisan up
php artisan oms:smoke-test --url=https://oms.sdcreativetech.com
```

### B. Restore on a NEW server (server lost)
1. Create the new VPS and run `deploy/scripts/server-setup.sh` (see [deployment.md](deployment.md)).
2. Copy the newest backup from the off-site bucket to the server.
3. Extract it. Use the archived `.env` as the starting point for the new `.env` (update `DB_PASSWORD` to the new server's credentials).
4. `deploy.sh --first-run` **without** seeding, or simply restore the dump over the freshly migrated database (step A.4), then restore the files (A.5).
5. Point DNS to the new IP. The certificate is issued by `server-setup.sh`.
6. Run the smoke test. Phones keep working: the app uses the domain, not the IP.

### C. Recover a single deleted record
Restore into the scratch database instead of the live one, then copy only what is needed:
```bash
php artisan oms:backup-verify-restore --keep     # restores the newest backup into oms_restore_check
mysql -u oms -p oms_restore_check -e "SELECT * FROM products WHERE tenant_id=12 AND sku='ABC-1'"
```
Ledger, payments, orders and subscription history are append-only in the application, so most "lost" business history can be traced in the Activity log first.

## Recovery objectives
| Objective | Value with the default schedule |
|---|---|
| RPO (max. data loss) | up to 24 h (daily backup) — reduce by scheduling `backup:run --only-db` more often |
| RTO (time to restore) | ~30 min same server · ~1–2 h on a new server (with off-site copy) |

## Rules
- Store `BACKUP_ARCHIVE_PASSWORD` in a password manager **and** offline. Without it the backups are unreadable.
- Keep at least one off-site copy.
- Do a manual restore drill (B) on a spare machine every 3 months and note the date in `docs/progress.md`.
