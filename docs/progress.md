# Progress Log

## Current stage: **Stage 1B (Super Admin Portal) complete → next: Stage 1C (Business Portal)**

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
