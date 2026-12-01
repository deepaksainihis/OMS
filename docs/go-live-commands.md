# Go-live: exact commands (oms.sdcreativetech.com)

Already done by the developer: server code deployed, database created and migrated, Super Admin seeded, backups working, publishing command (`oms:publish-apk`) installed.

## 1. Hosting panel (one time, no commands)
1. **Cron Jobs:** add, every minute (`* * * * *`):
   ```
   cd /var/www/c4b803a9-a978-4070-9d93-9ed5b662457d/oms/current/backend && /usr/bin/php artisan schedule:run >> /dev/null 2>&1
   ```
2. *(Optional, for the weekly restore test)* **Databases:** create `sdcreati1_omsrestore` and give the user `sdcreati1_oms` ALL privileges on it.
3. Change the **SSH password** and the **DB password** (both were shared in chat). If you change the DB password, update `DB_PASSWORD` in step 2.

## 2. Server (one time) — PowerShell on your PC
```powershell
ssh sdcreati1@45.199.139.16
```
then on the server:
```bash
cat ~/oms/shared/FIRST-LOGIN.txt                     # Super Admin password -> sign in, change it
grep BACKUP_ARCHIVE_PASSWORD ~/oms/shared/.env       # save this in your password manager
nano ~/oms/shared/.env                               # MAIL_HOST, MAIL_PORT, MAIL_USERNAME, MAIL_PASSWORD, MAIL_SCHEME (tls/ssl)
cd ~/oms/current/backend
php artisan config:cache                             # REQUIRED after every .env change
php artisan oms:smoke-test --url=https://oms.sdcreativetech.com
rm ~/oms/shared/FIRST-LOGIN.txt                      # after you changed the Super Admin password
exit
```

## 3. Build PC (one time) — PowerShell
```powershell
cd "D:\Deepak Saini\OMS"

# a) Password-less SSH (the release script connects 3 times)
ssh-keygen -t ed25519                                 # press Enter 3x (default file, no passphrase) — skip if you already have one
Get-Content $env:USERPROFILE\.ssh\id_ed25519.pub | ssh sdcreati1@45.199.139.16 "cat >> ~/.ssh/authorized_keys && chmod 600 ~/.ssh/authorized_keys"
ssh sdcreati1@45.199.139.16 "echo key-login-ok"      # must NOT ask for a password

# b) Release signing key (choose and keep the password)
powershell -ExecutionPolicy Bypass -File mobile\android\create-release-key.ps1
# BACK UP  %USERPROFILE%\.oms\oms-release.jks  + its password (password manager + offline copy)
```

## 4. Every APK release — one command
```powershell
cd "D:\Deepak Saini\OMS"
powershell -ExecutionPolicy Bypass -File deploy\scripts\release-apk.ps1 -VersionName 1.0.4 -Notes "First production release"
```
The script bumps the version, builds, verifies (package `com.sdcreativetech.oms`, release-signed, HTTPS only), uploads and publishes. The APK then appears in every Business Portal under **Download app** and in Super Admin → **App releases**. There is no manual upload.

Next releases: `powershell -ExecutionPolicy Bypass -File deploy\scripts\release-apk.ps1` (auto next version) or with `-VersionName 1.1.0 -Notes "..."`. Add `-Mandatory` for a required update.

## 5. Server code updates (when the backend changes)
```powershell
cd "D:\Deepak Saini\OMS"
bash deploy/scripts/package-release.sh                                  # prints dist/oms-<commit>.tar.gz
scp dist/oms-<commit>.tar.gz sdcreati1@45.199.139.16:oms/uploads/
ssh sdcreati1@45.199.139.16 "bash ~/oms/cpanel-deploy.sh ~/oms/uploads/oms-<commit>.tar.gz"
# rollback: ssh sdcreati1@45.199.139.16 "bash ~/oms/cpanel-deploy.sh --rollback"
```
