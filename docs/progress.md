# Progress Log

## Current stage: **Stage 1A (Foundation) complete → next: Stage 1B (Super Admin Portal)**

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
