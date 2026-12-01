# Progress Log

## Current stage: **Stage 3 (production readiness) complete locally → waiting for server details to deploy**

### 2026-12-01 — Stage 3: production readiness ✅ (everything that can be done without the VPS)
| Spec item | Done |
|---|---|
| Security review | `composer audit`: no advisories. **Security headers** on every response (nosniff, SAMEORIGIN, referrer/permissions policy, COOP, HSTS on HTTPS, no-store on API/private files); HTTPS forcing (`OMS_FORCE_HTTPS`); stronger production password policy; optional **admin IP allow-list** (`OMS_ADMIN_ALLOWED_IPS`, 404 to others); private-file serving route disabled; secure/encrypted session cookies in the production template; Nginx login rate limit + fail2ban; MySQL bound to localhost; dedicated PHP-FPM user |
| API authorization review | Automated: **every** API / portal / admin route must have authentication except an explicit public allow-list (`TenantIsolationSweepTest`) |
| Tenant isolation penetration tests | Automated sweep: all 15 parameterised portal + API routes (GET and POST actions) called by business A with business B's ids → all 403/404, B's data unchanged; **new routes fail the test until covered** |
| Database index optimisation | Review of hot paths + migration `2026_12_02_000001_add_performance_indexes` (orders by payment status / creator, pending payments, product listing, activity filter, subscription access check) |
| Concurrent stock validation | Done in Stage 2 (6-process test) |
| Subscription expiry scheduler | Hourly; cron line installed by `server-setup.sh`; heartbeat shown on System health |
| Backup automation | `spatie/laravel-backup` 10.3: daily encrypted (AES-256) ZIP of the database (single-transaction dump, gzip) + `storage/app` + `.env`; retention; verify after creation; health monitor with email alerts; optional off-site S3-compatible copy; database backup before every deploy |
| **Backup restoration testing** | `php artisan oms:backup-verify-restore` restores the newest backup into `oms_restore_check` and compares every table; weekly + on demand. **Verified locally: 38/38 tables restored with exact row counts** |
| Error monitoring | Self-hosted **System health** page (Super Admin): DB/migrations, scheduler, backups, last restore test, storage, failed jobs, errors (24 h + list of last 72 h), production-settings check; buttons *Run backup now* / *Test restore*. No external service needed (Sentry can be added later if wanted) |
| Application logging | Daily logs (14 days), `request_id` on every log line + `X-Request-Id` response header, `tenant_id` + `user_id` context |
| Activity auditing | Portal sign-in / sign-out / **failed sign-in** logging; **Activity log** screens for owners (own business) and Super Admin (all, filter by business) |
| Server deployment / SSL / production config | `deploy/scripts/server-setup.sh` (Ubuntu 24.04: packages, firewall, fail2ban, DB + random password, FPM pool, Nginx, Let's Encrypt + renewal, cron), `deploy/scripts/deploy.sh` (backup → maintenance → pull → composer → migrate → caches → FPM reload → up → smoke test), `deploy/nginx/oms.conf`, `deploy/php/oms-fpm-pool.conf`, `backend/.env.production.example`. Config/route/view/event/Filament caching verified locally |
| Android release signing | Gradle signs with `android/key.properties` (git-ignored) when present; `create-release-key.ps1` creates the keystore outside the repo. **Production builds are HTTPS-only** (verified with aapt2); Wi-Fi HTTP only with `OMS_ALLOW_LAN_HTTP=1` |
| APK distribution | App releases (Super Admin) → Business Portal *Download app* (authenticated, private storage) |
| Production smoke tests | `php artisan oms:smoke-test --url=…` (health + PDF/Excel + live endpoints, headers, HTTPS redirect); run by `deploy.sh`. Verified locally against the dev server |

**Documents:** `deployment.md`, `backup-and-recovery.md`, `environment-config.md`, `api-documentation.md`, `guides/admin-user-guide.md`, `guides/business-owner-guide.md`, `guides/android-user-guide.md`.

**Bugs prevented:** `env()` calls outside config files (would silently break after `config:cache` in production) replaced with config lookups.

**Tests:** backend **116 passed (654 assertions)**; app 9 unit tests; Gradle release config verified by building both APK variants and inspecting them.

**Client details received (2026-12-02):** server `45.199.139.16` (cPanel shared hosting, user `sdcreati1`), document root `~/oms.sdcreativetech.com`, domain `https://oms.sdcreativetech.com`, Android application ID **`com.sdcreativetech.oms`** (final). The owner manages the release keystore and the SMTP account.

**Done for this target:** application ID changed; release builds default to `https://oms.sdcreativetech.com/api/v1`; shared-hosting deployment kit (`deploy/cpanel/*`, `deploy/scripts/package-release.sh`, `deploy/scripts/cpanel-deploy.sh`) with release folders, atomic switch, rollback, document-root front controller and cron install; `.env.production.example` filled in for this host; [deployment.md](deployment.md) §A.

**First production deployment (2026-12-02):**
- **Release `20261202001944`** (commit `7b19ffb`) is live at https://oms.sdcreativetech.com.
- **Host:** LiteSpeed, PHP 8.4, MariaDB 11.4.
- **Database:** 38 tables migrated; platform data seeded (2 plans, Super Admin `admin@sdcreativetech.com`, no demo data). The first-login password is in `~/oms/shared/FIRST-LOGIN.txt` (mode 600) and was cleared from `.env`.
- **Smoke test:** every check passes except the scheduler heartbeat. Cron must be added in the hosting panel (`crontab` is blocked in the container).
- **Backups:** a manual backup was created and verified (encrypted zip with the DB dump and `.env`).
- **Fixed during deployment:**
  - Packaging produced CRLF line endings (now forced to LF).
  - The document root inherited a restrictive umask, so CSS/JS returned 404. The deploy script now sets `umask 022` and fixes permissions.

**First production APK (2026-12-02):** **OMS 1.0.4 (code 5)** is published with `deploy/scripts/release-apk.ps1`, with no manual upload:
- Package `com.sdcreativetech.oms`, signed with the owner's release key, HTTPS only, 68.5 MB.
- The server copy's SHA-256 matches the build.
- `/api/v1/app/version` reports 1.0.4.
- The download needs a business login (anonymous requests redirect to the login page; there is no public file path).

Fixed along the way:
- The *Activity log* pages crashed (Filament closure parameter names).
- Expected business-rule exceptions were written to the error log.
- `create-release-key.ps1`: non-ASCII characters broke it under PowerShell 5.1; the password is now verified against the keystore and escaped for `.properties` (a `\` broke signing).
- `release-apk.ps1`: a regex was damaged by an edit.

**Open:**
1. Cron job in the panel.
2. Restore-check database `sdcreati1_omsrestore`.
3. SMTP settings.
4. Change the SSH and DB passwords that were shared in chat.
5. Back up the release keystore.

### 2026-12-01 — App 1.0.2 / 1.0.3: invoices and after-sale actions in the app (requested before Stage 3)
- **1.0.2 Share invoice:** order success and order detail screens download the invoice PDF and open the Android share sheet (WhatsApp, email, print). Shown only with `invoices.view` and the plan feature `invoice`; the API session now includes plan `features`. Packages: `share_plus`, `path_provider`.
- **1.0.3 After-sale actions** (each shown only with the permission and when the order's state allows it; the server re-checks both):
  - **Collect payment** (`payments.create`): cash / cheque / online against the balance due.
  - **Return items** (`returns.create`): quantity per line (decimal units allowed), restock toggle, live **refund preview from the server**, refund now by cash / cheque / online.
  - **Cancel order** (`orders.cancel`): reason + refund method if something was paid.
  - **Cheque cleared / bounced** (`payments.create`).
- New API endpoints (see `api-documentation.md`): payments, return preview, returns, cancel, cheque settle. Same own-orders and tenant isolation as order viewing.
- **Fix:** placing an order *with payments* now also requires `payments.create` (`PAYMENT_NOT_ALLOWED`). `balance_due` always has 3 decimals.
- Default roles: managers and owners can do all actions; sales employees can collect payments but not return or cancel; guests can do none of them. Owners can change this per role.
- Tests: backend **114 passed (632 assertions)**, incl. 5 new API tests (manager flow with preview = actual refund, sales employee limits, own-orders and cross-tenant 404s, cheque settle, error envelope); app **9 unit tests**. APK **1.0.3** published (Wi-Fi build).

## Stage 2 complete (reviewed and continued by the client on 2026-12-01)

Stage 1 demo **approved** by the client on 2026-12-01.

### 2026-12-01 — Stage 2: functional backend completion ✅
Most of Stage 2 (real database, tenancy, subscriptions, order engine, REST API, Flutter on the real API) was already built during Stage 1. This stage added the rest.

**New dependencies** (already listed in `architecture.md`): `barryvdh/laravel-dompdf` 3.1 (dompdf 3.1), `maatwebsite/excel` 4.0 (PhpSpreadsheet 5).

| Feature | Details |
|---|---|
| **Invoices** (plan feature `invoice`) | Issued automatically at order placement: own number `INV-YYYY-NNNNNN`, frozen business snapshot (name, address, GSTIN/VAT no., footer) + customer snapshot. PDF (A4, ~28 KB with font subsetting): TAX INVOICE / INVOICE, HSN, per-line discount/taxable/tax, tax summary per rate (CGST+SGST or IGST, or VAT), round-off, amount in words (Indian lakh/crore for INR), payment status & payments, CANCELLED watermark. Download: order page **Invoice PDF** (`/business/orders/{id}/invoice`) and API `GET /api/v1/orders/{id}/invoice` (`?download=1` for attachment). Same isolation as orders (other business / other employee → 404) |
| **Excel export** (plan feature `excel_export`, permission `orders.export`) | Orders list → **Export to Excel**: date range + status. Sheet 1 *Order Summary*, sheet 2 *Order Items* (spec §4B columns + currency, returned, paid). Sales employees export only their own orders |
| **Product import / export** (plan feature `product_import`) | Products → **Import / Export**: template download, export all (same layout), import .xlsx/.csv matched by SKU. New SKUs are created with opening stock in the ledger; existing ones are updated (**stock never changed by import**); categories auto-created; tax must exist; barcodes unique; **all-or-nothing** with per-row error messages; plan product limit checked for the whole file; max 2000 rows |
| **Reports** (permission `reports.view`) | Sales → **Reports**: period presets / custom range in the business timezone. Net sales, orders, cancelled, tax, discounts, returns, collected, outstanding; by day, by employee, top products, **tax summary per rate (GST)**, payments by method; **Download Excel** (6 sheets) |
| **Concurrency** | Verified with 6 parallel PHP processes buying the last 3 units: exactly 3 orders, stock 0, ledger consistent |

**Bug fixed (found by the concurrency test):** simultaneous *first* orders of the year failed while creating the numbering row (MySQL REPEATABLE READ snapshot hid the winner's row from `createOrFirst`). Now INSERT IGNORE + locking read.

**Tests:** **109 passed, 571 assertions** (MySQL). New: invoices (6), export/import (5), reports (2), concurrency (1, stable over repeated runs), super admin login form (1). Full matrix in `docs/testing.md`.

**Not done / proposals for later**
- Invoice download/share inside the Android app (the API endpoint exists; needs `share_plus`/`path_provider` packages).
- Credit notes for returns (returns are shown on the invoice's paid/balance lines and in reports; a separate GST credit note document is not generated).
- Queued (background) exports for very large date ranges. Exports are synchronous today, which is fine for typical shop volumes.

### 2026-12-01 — Phone build for the office Wi-Fi
- Dev server moved to **port 8088** on all interfaces (`start-dev.bat`). Port 8000 on this PC is used by another local project (`D:\HIPL\fingerprint`), so a phone on 8000 would have reached that project.
- APK **1.0.1** built with `API_BASE_URL=http://192.168.1.71:8088/api/v1` and published as the active app release (Business Portal → Download app). 1.0.0 (emulator build) was deactivated.
- Release builds allow plain HTTP only for `192.168.1.71` and `10.0.2.2` (`mobile/android/app/src/main/res/xml/network_security_config.xml`). ⚠️ **Must be removed for production (Stage 3, HTTPS).**
- If the PC's Wi-Fi IP changes (DHCP), the APK must be rebuilt. Better: reserve 192.168.1.71 for this PC in the router.

### 2026-12-01 — Stage 1D: REST API + Flutter Android app ✅
**Change from the original Stage 1 plan:** the app was meant to run on mock data. Because the real order engine already existed, the **real REST API** was built and the app uses it directly (no mock layer). Orders placed in the app appear live in the Business Portal.

**REST API v1** (`docs/api-documentation.md`): token login (business code + username / mobile / email, or guest PIN; tokens expire after 30 days, guests at end of day), session payload (permissions, currency, tax mode, discount limits, access state), dashboard, categories, product search, barcode/SKU lookup, customers (list/add), cart quote, place order (Idempotency-Key), order history and detail. Standard envelope and stable `error_code`s; login and API rate limits; `/auth/me` stays available while a business is blocked so the app can explain why.

**Flutter app** (`mobile/`, Flutter 3.50 / Dart 3.14, Riverpod 3, dio, go_router, flutter_secure_storage, mobile_scanner):
- Login (employee / guest tabs, remembered business code, "forgot password" guidance), splash with offline retry, blocked screen (suspended / unpaid / expired), grace banner.
- Home (today's orders and sales, own or all by permission; quick New order / Scan), Sell (search by name/SKU/barcode, category chips, stock and low-stock hints), scanner (camera + torch + manual code entry), add-to-cart sheet (decimal quantities for kg/l, stock check).
- Cart: quantity steppers, item and order discounts (only with `orders.apply_discount`, % limits shown), customer picker (search, walk-in, add new with state for IGST), **live server quote** with CGST/SGST/IGST/VAT and round-off.
- Checkout: line summary, split payments (cash / cheque with number + bank + date / online with channel + reference), pay later, guest name, notes, place order with a per-checkout idempotency key (retry-safe), success screen with the server order number.
- Order history (paged) and order detail (items, tax breakdown, payments, balance due).
- 401 → back to login; 403 access codes → blocked screen; network errors show retry states.

**Build:** `flutter build apk --release` → `mobile/build/app/outputs/flutter-apk/app-release.apk` (67.7 MB universal; signed with the debug key until Stage 3). Registered as app release 1.0.0 in the demo database (Business Portal → Download app). It targets the **emulator** URL `http://10.0.2.2:8000/api/v1`; for a physical phone rebuild with `--dart-define=API_BASE_URL=http://<PC-IP>:8000/api/v1` and run the server with `--host=0.0.0.0`.
- NDK pinned to the installed 27.1 (`android/app/build.gradle.kts`). Plugins request 28.2; NDKs are backward compatible and the build succeeds with a warning. Install NDK 28.2 later via Android Studio if desired.
- `kotlin.incremental=false` (Windows cross-drive Kotlin cache bug).

**Fixes found by tests:** new orders without payments lacked zeroed totals in memory (500 in the API); quote keys are now snake_case.

**Tests:** backend **94 passed (483 assertions)**, including 10 API tests: login variants, generic failures, identifiers per business, inactive and blocked businesses, suspension of live tokens, token expiry and revocation, guest PIN, cross-business isolation (product/barcode/order/customer 404, forged tenant_id ignored), server pricing, idempotency, error envelope, and permissions plus own-orders scope. Flutter: `flutter analyze` (no errors or warnings) + 7 unit tests (cart merging, request body has inputs only, money formatting per currency, access codes, quote parsing).

**Not done / deferred**
- Widget/integration tests on a device or emulator (no emulator available in this session).
- Offline order queue (not in scope; the app requires connectivity and retries safely).
- Release signing, app icon and splash branding → Stage 3.

### 2026-12-01 — Stage 1C: Business Portal ✅
**Order engine (shared by the portal and the upcoming API/APK)**
| Service | Responsibility |
|---|---|
| `Pricing\PricingService` | Implements the calculation in `architecture.md` §5: line and order discounts (fixed / %, limits), proportional order-discount allocation (remainder to the largest line), tax-exclusive / inclusive, GST CGST+SGST vs IGST (customer state ≠ business state), standard VAT, rounding to currency minor units (0/2/3), optional round-off |
| `Orders\OrderService` | `quote()` (cart preview) and `place()`: one transaction with product rows locked in id order, aggregated stock check, server pricing, item snapshots, ledger "sale" entries, payments, idempotency key. `cancel()`: restocks everything and refunds what was paid |
| `Orders\PaymentService` | Cash / cheque (number + bank + date, **pending until cleared**, can bounce) / online (channel + reference). No overpayment, refunds ≤ paid; derives Unpaid / Partially paid / Paid / **Refunded** |
| `Orders\ReturnService` | Partial or full returns (qty ≤ remaining), pro-rata refund from stored line values (last units take the exact remainder; round-off goes with the final return), restock or not (damaged), optional refund payment |

**Business Portal (`/business`)** — every screen checks **permissions** (not role names); records of other businesses return 404.
| Area | What it does |
|---|---|
| Dashboard | Setup reminder; today's and this month's sales (net of returns, excluding cancelled), orders, products (+ low stock), customers, employees, stock value at cost; recent orders; low-stock list with an inline "Adjust stock" action |
| Catalog | Products: SKU unique per business, category, unit (decimal units), tax rate, HSN, cost/selling price, alert level, multiple barcodes/QR codes (unique per business), image, opening stock through the ledger, plan product limit (create + reactivate), tabs (active / low stock / inactive), search by name/SKU/barcode, view page with stock movement history, adjust stock (add / deduct / counted). Categories (delete only when empty). Stock movements ledger with filters |
| Sales | Orders: list (tabs: today, payment due, with returns, cancelled; filters by date range, customer, employee, status, payment); sales employees see only their own orders. Order page: snapshot items, amounts with the GST breakdown, payments & refunds, returns; actions: record payment, return items (per-line qty, restock toggle, refund method), cancel (with refund), cheque cleared / bounced. Customers: CRUD (state + GSTIN for IGST), purchase total, order history; the walk-in customer is protected |
| Team | Employees: create/edit with role, unique username/mobile/email per business, reset password (signs out of the app), activate/deactivate, employee limit shown and enforced. Roles & permissions: edit each role's permissions by area, create custom roles; owner and guest roles are locked |
| Settings | Business settings / first-time setup: contact details, state (GST), timezone, **currency (locked after the first order)**, tax mode, GSTIN/VAT no., tax-inclusive prices, round-off, discount limits, **guest mode + PIN** (if the plan allows), invoice footer. Tax rates. Subscription (read-only plan, period, payments) |
| Download app | Latest APK (private download for signed-in users) + sign-in instructions with the business code |

**Demo data** now includes orders for SHARMA (split cash+UPI, inter-state IGST B2B with a pending cheque, partial return with card refund, cancelled + refunded, unpaid) and GREEN (kg/litre items, VAT-inclusive AED, partial bank transfer).

**Fixes found along the way**
- Cancelling an order recalculated the payment status before the status changed. It now shows **Refunded**.
- Unauthenticated web requests now redirect to the correct portal login (previously a 500 "Route [login] not defined").
- Return form: the maximum quantity is now taken from the order item, not a display-only field.

**Tests:** 84 passed (363 assertions). New in this stage: 16 pricing cases (hand-calculated GST/IGST/VAT/allocation/round-off/currency decimals/invalid discounts), 9 order lifecycle tests (snapshots, rollback on insufficient stock, cross-tenant product/customer rejected, idempotency, permissions and guest rules, payment reference rules, cheque clearing, cancellation, partial → full return with exact refunds), and 8 Business Portal tests (all pages render, other businesses' records 404, sales employee restrictions and own-orders only, product creation with opening stock + duplicate SKU + plan limit, employee creation + limit, payment/return/cancel from the order page, settings guest mode + currency lock, APK download auth).

**Deferred (per roadmap)**
- Invoice PDF and Excel export → Stage 2.
- Product import → Stage 2 (plan feature exists).
- True parallel-request overselling test → Stage 2/3 (row locking is in place).

### 2026-12-01 — Stage 1B: Super Admin Portal ✅
**Built (`/admin`)**
| Area | What it does |
|---|---|
| Dashboard | Stats: total / active / pending / suspended businesses; pending payments (count + amount); active, grace, scheduled and expired subscriptions; revenue this month / year (approved payments). Tables: payments awaiting approval (approve/reject inline) and renewals due within 15 days or in grace (renew/extend inline) |
| Businesses | List (search, status and demo filters, live access badge, paid-until date). Register business (details, currency, tax mode, timezone, grace override, owner login, plan + cycle → provisioning). View: access status and reason, current plan/period, product and employee usage against limits; tabs for Subscriptions, Payments, Employees (read-only, with roles) and Activity (history). Actions: record payment, renew/change plan, edit, suspend (with reason), reactivate. Business code is immutable; currency is locked after the first order |
| Plans | CRUD; billing cycles, monthly/yearly prices, product and employee limits (empty = unlimited), 5 feature toggles; activate/deactivate; businesses on each plan; delete only if never used |
| Subscriptions | Tabs (all, active & grace, pending payment, expiring in 15 days, expired) and filters; detail view with payments and history. Actions: record payment, extend (days + reason), suspend, resume, cancel |
| Payments | Tabs (pending, with badge / approved / rejected / all). Record payment (business → subscription → amount, method, reference, date). Approve / reject (reason) — **super admins only** |
| Platform settings | Default grace days, subscription currency, platform timezone (super admins only; logged) |
| App releases | Upload the common APK (private storage, up to 100 MB), version name/code, mandatory flag, release notes |

**Access enforcement (spec §8)**
- `TenantAccessService` decides access from **dates** on every request, in this order: manual suspension → pending payment → subscription suspended → active → grace (allowed, with warning) → expired. Manual suspension is reported separately from expiry.
- `EnsureTenantAccess` middleware on the Business Portal: blocked users are redirected to a read-only **Access restricted** page (owners see plan, period and payment history). During grace, a "Renewal due" banner shows on every page. The API will get a 403 JSON response with the same `error_code`.
- `subscriptions:process` (scheduled hourly) moves subscriptions to grace, expired, or from scheduled to active. Access never depends on it having run.
- Renewal rules are date-based: early renewal → scheduled after the current period; during grace → continues from the old end date; after expiry → starts on approval.
- Plan change: upgrade or downgrade creates a pending subscription. A downgrade is refused while usage exceeds the new limits (`PLAN_LIMIT_EXCEEDED`). `PlanLimitService` will enforce limits on product/employee creation in Stage 1C.

**Fixes found by tests**
- Settings precedence: a caller's fallback could override the configured default (grace days could silently become 0). Now: stored value → config default → caller fallback.
- Filament injects closure parameters by name, so tab query closures must use `$query`.

**Tests:** 51 passed (196 assertions). New in this stage: access decisions (pending, grace, expiry, zero grace, suspension vs expiry, subscription suspend/resume), extend/cancel, scheduler transitions, scheduled renewal start, downgrade guard, every admin page renders, business registration, unique business code, approval from the payments list, support admin cannot approve or open settings, suspend/reactivate from the UI, plan creation, settings save, and Business Portal blocking/grace banner/restore after renewal.

**Not included / deferred**
- Platform user management screen (super admin + support admin are seeded). Can be added if needed.
- Revenue charts (stats only for now).

### 2026-12-01 — Stage 1A: Foundation ✅
**Environment installed**
| Tool | Version | Location / notes |
|---|---|---|
| PHP | 8.3.37 | `%LOCALAPPDATA%\Microsoft\WinGet\Packages\PHP.PHP.8.3_…` (intl, pdo_mysql, gd, zip, bcmath, opcache enabled). XAMPP PHP 8.2 stays first on the *system* PATH, so call PHP 8.3 explicitly (see `backend/CLAUDE.md`) |
| MySQL | 8.4.9 LTS | Data `D:\mysql8\data`, config `D:\mysql8\my.ini`, **port 3307** (XAMPP MariaDB keeps 3306). Start: `D:\mysql8\start-mysql.bat`; optional auto-start service: run `D:\mysql8\install-service-as-admin.bat` as Administrator. Passwords in `D:\mysql8\*.txt` (outside the repo) |
| JDK | Temurin 17.0.21 | `JAVA_HOME` set by installer |
| Flutter | 3.50.1 (Dart 3.14) | `C:\src\flutter`, added to user PATH |
| Laravel | 13.44.1 | `backend/` |
| Filament | 5.12 | panels `/admin`, `/business` |
| spatie/laravel-permission | 8.5 | teams mode, team key = `tenant_id` |
| Sanctum | 4.5 | APK tokens (API in Stage 1D/2) |

**Built**
- Migrations for all tables in `database-design.md` (platform, tenant core, sales/ledger/returns/payments/logs). `users` is created after `tenants`.
- 17 enums with Filament labels and colours.
- 25 Eloquent models in `app/Models` (flat namespace; simpler than the Platform/Tenant sub-folders first proposed).
- Tenancy core (`app/Tenancy`): `TenantContext` (request-scoped; set / bypass / runAs), a **fail-closed** `TenantScope`, the `BelongsToTenant` trait (stamps `tenant_id`, blocks cross-tenant writes and tenant_id changes), and `TenantUserProvider` + a custom Sanctum token model (user lookup before the tenant is known).
- Middleware: `ResolveTenant` (business panel/API) and `EnterPlatformContext` (admin panel), both registered as *persistent* so Livewire requests keep the context.
- Separate auth guards: `platform` (platform_users) for `/admin`, `web` (tenant users) for `/business`.
- Custom Business Portal login: **business code + username/email/mobile + password**, tenant-bound lookup, generic errors, rate-limited.
- Services: `NumberSequenceService` (ORD/INV/RET-YYYY-NNNNNN, row-locked), `InventoryService` (only writer of stock; ledger + locked balance; decimal-unit rules), `SubscriptionService` (pending → record payment → approve; scheduled early renewal; grace renewal from the old end date; history), `PermissionCatalog`, `TenantProvisioningService` (spec §4A steps).
- `config/oms.php`: currencies (with decimal places), units, GST states, platform/tenant defaults, permissions, role templates.
- Seeders: `PlatformSeeder` (settings, permissions, Monthly/Yearly plans, super admin + support admin), `DemoSeeder` (demo only, never in production).
- DEMO badge in both panels when `OMS_DEMO_MODE=true`.

**Demo data** (`php artisan migrate:fresh --seed`)
| Business code | Business | Currency / tax | Status | Logins (password `Demo@123`) |
|---|---|---|---|---|
| SHARMA | Sharma Electronics, Pune | INR, GST India | Active (Yearly) | owner, rahul (manager), priya (sales), amit (stock); guest PIN 1234 |
| GREEN | Green Grocers, Dubai | AED, VAT (tax-inclusive), kg/litre items | Active (Monthly) | owner, omar (manager), sara (sales) |
| PATEL | Patel Hardware | INR, GST India | Pending payment (payment recorded, awaiting approval) | owner |

Super Admin: `superadmin@oms.test` / `Admin@12345`. Support admin (cannot approve payments): `support@oms.test` / `Admin@12345`. **Demo credentials only. Change them before any shared deployment.**

**Tests:** `php artisan test` → **31 passed, 95 assertions** (MySQL `oms_testing`). They cover the tenant scope (fail-closed, isolation, cross-tenant writes, mass assignment, per-tenant uniqueness), inventory ledger, numbering, the subscription lifecycle, and portal login/access separation.

**Known limitations / deferred**
- No admin/business screens yet beyond dashboard + login (Stage 1B/1C).
- `EnsureTenantAccess` (suspension / expiry / grace blocking) is designed but not wired. It comes with Stage 1B/1C, together with the subscription expiry scheduler.
- API routes are not implemented yet (Stage 1D/2).
- Composite (tenant_id, id) foreign keys were not added. Same-tenant references are enforced by the scope and validation; this is a Stage 3 hardening option.

**Next:** Stage 1B — Super Admin Portal (dashboard, businesses, plans, subscriptions, payments, platform settings).

### 2026-12-01 — Decisions recorded
- All 12 open decisions resolved (see `development-roadmap.md` §Decisions): multi-currency per business, tax modes (none/standard/GST India), decimal quantities, calendar-year numbering, partial returns, payments with cash/cheque/online references, guest mode, grace period, one domain.
- Updated architecture, database design, tenant isolation, subscription workflow and API docs to match.
- Moved the master prompt to `docs/master-specification.md`; created `README.md` and `.gitignore`; `git init` (branch `main`) + initial commit.
- Environment check for installs (winget available): PHP 8.3.37 (`PHP.PHP.8.3`), MySQL 8.4 LTS (`Oracle.MySQL`), JDK 17 (`EclipseAdoptium.Temurin.17.JDK`). Flutter has no official winget package, so it is installed from the official zip. XAMPP MariaDB is currently listening on port 3306, so MySQL 8 needs port **3307** (or MariaDB must be stopped).

**Next:** install the toolchain → start Stage 1A (Laravel + Filament skeleton, migrations, demo seeders).

### 2026-12-01 — Stage 0
**Done**
- Read the full master specification (`readme.md`).
- Inspected the workspace: empty apart from `readme.md`; not a git repo; no existing code to reuse.
- Environment audit: PHP 8.2.12 (XAMPP, no `intl`), Composer 2.8.12, MariaDB 10.4.32, Node 22.18, Git 2.50, Android SDK present; Flutter, Dart and JDK missing.
- Created the Stage 0 deliverables:
  - `docs/architecture.md` — architecture, folder structure, layering, pricing draft, concurrency, dependencies
  - `docs/database-design.md` — Mermaid ER diagram, table relationships, added tables with justification
  - `docs/tenant-isolation.md` — tenant resolution & enforcement design
  - `docs/subscription-workflow.md` — subscription state machine & enforcement
  - `docs/api-documentation.md` — API structure proposal
  - `docs/development-roadmap.md` — stages, Stage 1 checklist, screens & navigation, risks, open decisions

**Pending**
- Your answers to the 12 open decisions in `development-roadmap.md`.
- Your approval of the Stage 0 architecture → then start Stage 1A (Foundation).

**Files modified:** none (`readme.md` untouched).
