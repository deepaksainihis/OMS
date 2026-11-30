# OMS Backend — Agent Guidelines

Laravel 13 + Filament 5 backend for the multi-tenant OMS. Requirements live in `../docs/master-specification.md`; design decisions in `../docs/`. Keep `../docs/progress.md` updated after each significant task.

## Environment (local Windows dev)
- Use **PHP 8.3** explicitly. The system PATH puts XAMPP PHP 8.2 first:
  `export PATH="/c/Users/Admin/AppData/Local/Microsoft/WinGet/Packages/PHP.PHP.8.3_Microsoft.Winget.Source_8wekyb3d8bbwe:$PATH"`
  Composer: `php /c/ProgramData/ComposerSetup/bin/composer.phar ...`
- MySQL 8.4 on **127.0.0.1:3307** (DBs `oms`, `oms_testing`). Start with `D:\mysql8\start-mysql.bat`.

## Non-negotiable rules
- Every tenant-owned model uses `App\Tenancy\BelongsToTenant`. Never trust a client-supplied `tenant_id`.
- Use `TenantContext::bypass()` only in platform (Super Admin) code, seeders and auth lookups.
- Money: `DECIMAL(15,3)` + `brick/math`, never floats. Quantities: `DECIMAL(12,3)`.
- Stock changes only through `InventoryService`; order/stock writes inside DB transactions with row locks.
- Financial, inventory and subscription history is append-only.
- Business logic in Services; thin controllers; Form Requests; Policies + spatie permissions (teams = tenant).
- Do not add dependencies without documenting their purpose in `../docs/architecture.md`.
- Run `php artisan test` before reporting a module complete.
