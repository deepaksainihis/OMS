# OMS — Multi-Tenant SaaS Order Management System

A multi-tenant order management platform for retail businesses:

- **Super Admin Portal** (`/admin`): manage businesses, plans, subscriptions and manual payments.
- **Business Portal** (`/business`): products, inventory, customers, employees, orders, invoices, exports.
- **Common Android APK** (Flutter): employees search/scan products, build carts, take payments and place orders through the REST API (`/api/v1`).

One Laravel backend and one shared MySQL 8 database. Tenants are isolated by `tenant_id`, which is always resolved on the server.

## Repository layout
```
backend/   Laravel app (API + Filament panels)   — created in Stage 1
mobile/    Flutter Android app                    — created in Stage 1
docs/      Specification, architecture and progress
```

## Documentation
| Document | Purpose |
|---|---|
| [docs/master-specification.md](docs/master-specification.md) | Full requirements (master prompt) |
| [docs/architecture.md](docs/architecture.md) | Architecture, pricing/tax rules, dependencies |
| [docs/database-design.md](docs/database-design.md) | ER diagram and tables |
| [docs/tenant-isolation.md](docs/tenant-isolation.md) | Tenant security design |
| [docs/subscription-workflow.md](docs/subscription-workflow.md) | Subscription lifecycle and grace period |
| [docs/api-documentation.md](docs/api-documentation.md) | API endpoints |
| [docs/development-roadmap.md](docs/development-roadmap.md) | Stages, checklist, screens, decisions |
| [docs/progress.md](docs/progress.md) | Completed and pending work |

## Requirements (development)
PHP 8.3 (with `intl`, `pdo_mysql`, `gd`, `zip`, `bcmath`), Composer 2, MySQL 8, Node 20+, Flutter (stable), JDK 17, Android SDK.

## Backend setup (local)
```bash
# 1. Start MySQL 8 (port 3307 on the dev machine)
D:\mysql8\start-mysql.bat

# 2. Install and configure (use PHP 8.3)
cd backend
composer install
cp .env.example .env          # set DB_HOST/DB_PORT/DB_DATABASE/DB_USERNAME/DB_PASSWORD
php artisan key:generate

# 3. Create schema + data (OMS_DEMO_MODE=true also loads the demo businesses)
php artisan migrate:fresh --seed

# 4. Run
php artisan serve --host=0.0.0.0 --port=8088   # http://127.0.0.1:8088/admin and /business (or run start-dev.bat)
php artisan test              # uses the oms_testing database
```

Demo logins are listed in [docs/progress.md](docs/progress.md). They are for local demos only.

## Operations & guides
| Document | For |
|---|---|
| [docs/deployment.md](docs/deployment.md) | Server setup, deploys, SSL, Android release |
| [docs/backup-and-recovery.md](docs/backup-and-recovery.md) | Backups, restore tests, disaster recovery |
| [docs/environment-config.md](docs/environment-config.md) | Every `.env` setting |
| [docs/testing.md](docs/testing.md) | Test strategy and coverage |
| [docs/guides/admin-user-guide.md](docs/guides/admin-user-guide.md) | Super Admin |
| [docs/guides/business-owner-guide.md](docs/guides/business-owner-guide.md) | Business owners |
| [docs/guides/android-user-guide.md](docs/guides/android-user-guide.md) | Employees using the app |
