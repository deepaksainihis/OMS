# Testing

## How to run
```bash
# Backend (PHP 8.3, MySQL test database `oms_testing` on 127.0.0.1:3307)
cd backend
php artisan test                 # or: php vendor/bin/phpunit --testdox

# Android app
cd mobile
flutter analyze
flutter test
```
Backend tests run against **real MySQL 8** (not SQLite), so row locking, JSON columns and decimal arithmetic behave as in production. `RefreshDatabase` wraps each test in a transaction. The concurrency test uses `DatabaseMigrations`, because separate worker processes must see committed data.

## Strategy
| Layer | What is tested | Where |
|---|---|---|
| Tenancy core | Fail-closed scope, per-tenant reads, cross-tenant writes blocked, tenant_id immutable / not mass-assignable, bypass & runAs, per-tenant unique identifiers | `tests/Feature/Tenancy` |
| Pricing (unit) | Hand-calculated GST CGST/SGST & IGST, VAT inclusive/exclusive, discount allocation, rounding per currency (0/2/3 decimals), round-off, invalid discounts | `tests/Unit/PricingServiceTest.php` |
| Orders | Server pricing, snapshots, rollback on insufficient stock, cross-tenant product/customer rejected, idempotency, permissions & guest rules, payment reference rules, cheque clearing, cancellation, partial → full returns | `tests/Feature/Orders` |
| Concurrency | 6 separate PHP processes buy the last 3 units at the same instant → exactly 3 orders, stock 0, ledger consistent, unique order numbers | `tests/Feature/Stage2/ConcurrentOrderTest.php` + `tests/Support/place_order_worker.php` |
| Subscriptions & access | Pending → active, renewals (early / grace / expired), scheduler transitions, grace days, suspension vs expiry, plan downgrade guard, only super admins approve | `tests/Feature/Services`, `tests/Feature/Auth/BusinessAccessEnforcementTest.php` |
| Portals | Every admin and business page renders; super admin login; business login (code + username/email/mobile); other business's records 404; permission-limited pages 403; product/employee plan limits; order actions | `tests/Feature/Admin`, `tests/Feature/Business`, `tests/Feature/Auth` |
| API | Login variants and generic failures, inactive / blocked businesses, token expiry & revocation, guest PIN, isolation (product, barcode, order, customer, forged tenant_id), pricing, idempotency, error envelope, permissions | `tests/Feature/Api` |
| Security (Stage 3) | Isolation penetration sweep over every parameterised portal/API route with another business's ids (GET + POST); every route must require auth except the public allow-list | `tests/Feature/Security` |
| Invoices / exports / reports | Invoice numbering & snapshots, PDF in portal + API, other business / other employee 404, historical accuracy after product & business edits, plan feature gate, amount in words; two-sheet Excel export limited to tenant and own orders; product import (create/update, all-or-nothing validation, feature + limit); sales report totals, returns, cancellations, tax summary, tenant-specific | `tests/Feature/Stage2` |
| App (Flutter) | Cart merging, request body contains inputs only (no prices / tenant id), currency formatting, access codes, quote parsing | `mobile/test` |

## Spec §13 coverage
| Spec item | Covered by |
|---|---|
| Super Admin / Business Owner / Employee login, invalid credentials, disabled employee, suspended tenant | PortalAccessTest, ApiTest |
| Cross-tenant product / customer / order / invoice / export access, tampered tenant IDs | TenantScopeTest, BusinessPortalTest, ApiTest, InvoiceTest, ExportImportTest |
| Pending / approved payment, active / expired subscription, manual suspension, renewal approval, plan upgrade & downgrade | SubscriptionServiceTest, TenantAccessServiceTest, SuperAdminPortalTest, BusinessAccessEnforcementTest |
| Create order, invalid product / customer, insufficient stock, product / order / invalid discount, concurrent orders, cancellation, inventory restoration | PricingServiceTest, OrderLifecycleTest, ConcurrentOrderTest, ApiTest |
| PDF generation, Excel export, historical price accuracy, tenant-specific reporting | InvoiceTest, ExportImportTest, SalesReportTest |

## Results
See `docs/progress.md` for the latest run per stage.

## Bugs found by tests (kept as regressions)
- Settings fallback overrode the configured default (grace days could become 0).
- Renewal start date depended on whether the scheduler had run.
- Cancelled + refunded orders showed "Unpaid".
- New orders without payments had empty totals in memory (API 500).
- **Concurrency:** the first orders of a year placed simultaneously failed while creating the numbering row (MySQL REPEATABLE READ snapshot). Fixed with INSERT IGNORE + locking read.
