# System Architecture — Multi-Tenant SaaS OMS

Status: **Stage 0 — approved with decisions (2026-12-01)**. See `development-roadmap.md` §Decisions.
Source of truth for requirements: `readme.md` (master specification).

---

## 1. Environment Discovery (local dev machine)

| Tool | Found | Required | Gap / Action |
|---|---|---|---|
| PHP | 8.2.12 (XAMPP, `D:\xampp\php`) | 8.3 (production target) | Install PHP 8.3 locally so dev = prod. Latest Laravel needs ≥ 8.3. |
| PHP `intl` ext | **not enabled** | Required by Filament | Enable `extension=intl` in `php.ini` |
| PHP ext: pdo_mysql, mbstring, gd, zip, xml, bcmath, fileinfo, openssl | present | Laravel, Excel, PDF | OK |
| Composer | 2.8.12 | 2.x | OK |
| Database | MariaDB 10.4.32 (XAMPP) | MySQL 8 | Install MySQL 8 locally (recommended) — MariaDB 10.4 differs in JSON, CHECK and locking behaviour |
| Node / npm | 22.18 / 10.9 | Filament asset build | OK |
| Git | 2.50 | Version control | OK — the project folder is **not** a git repo yet |
| Flutter / Dart | **not installed** | Android app | Install the Flutter stable SDK |
| JDK | **not installed** | Android builds | Install JDK 17 (bundled with Android Studio) |
| Android SDK | present (`%LOCALAPPDATA%\Android\Sdk`) | Android builds | OK |
| Docker | not installed | Not required | — |

**Existing code:** none. The folder holds only `readme.md`, so there is nothing to reuse and no risk of overwriting anything.

---

## 2. High-Level Architecture

```mermaid
flowchart LR
    subgraph Clients
      SA[Super Admin<br/>Browser]
      BO[Business Owner / Manager<br/>Browser]
      APK[Common Android APK<br/>Flutter]
    end

    subgraph VPS["Ubuntu 24.04 VPS — Nginx + PHP-FPM 8.3"]
      subgraph Laravel["Single Laravel application (backend/)"]
        AP["/admin — Filament Admin Panel<br/>guard: platform (session)"]
        BP["/business — Filament Business Panel<br/>guard: web (session)"]
        API["/api/v1 — REST API<br/>guard: sanctum (token)"]
        MW["Middleware: ResolveTenant → EnsureTenantAccess → Permission"]
        SVC["Services / Actions<br/>PricingService · OrderService · InventoryService<br/>SubscriptionService · TenantAccessService"]
        SCOPE["BelongsToTenant trait + global scope"]
      end
      DB[(MySQL 8<br/>single shared DB)]
      FS[(storage/<br/>images · invoices · APK)]
      CRON[Scheduler<br/>expiry · backups]
    end

    SA --HTTPS--> AP
    BO --HTTPS--> BP
    APK --HTTPS + Bearer token--> API
    AP & BP & API --> MW --> SVC --> SCOPE --> DB
    SVC --> FS
    CRON --> SVC
```

### Key points
- **One Laravel codebase** serves all three surfaces: two Filament panels and one REST API. They share models, services and tenancy enforcement, so isolation logic exists exactly once.
- **Two separate identity stores** (as specified):
  - `platform_users` → `platform` guard → `/admin` panel only.
  - `users` (tenant-owned) → `web` guard (portal) and `sanctum` (APK).
  The guards cannot cross: a tenant user can never authenticate into `/admin`.
- **Business Portal = Filament** (recommended over custom UI). It gives tables, filters, pagination, modals, confirmation dialogs and a consistent design system for free, which meets the §11 UI requirements quickly. We will **not** use Filament's URL-based tenancy feature. The tenant comes from the logged-in user only (see `tenant-isolation.md`).
- **Flutter APK** talks only to `/api/v1`. It never touches MySQL.
- **No Redis, queues, microservices or containers.** Cache, sessions and queue use the `database` driver. A queue worker is added only if PDF/Excel generation becomes slow (to be justified then).

---

## 3. Recommended Project Folder Structure (monorepo)

```
OMS/
├── README.md                 ← project overview & setup (see note below)
├── docs/                     ← all §16 documents
│   ├── master-specification.md
│   ├── architecture.md
│   ├── database-design.md
│   ├── tenant-isolation.md
│   ├── subscription-workflow.md
│   ├── api-documentation.md
│   ├── development-roadmap.md
│   ├── progress.md
│   ├── testing.md            (Stage 1+)
│   └── deployment.md         (Stage 3)
├── backend/                  ← Laravel app (API + both Filament panels)
│   ├── app/
│   │   ├── Enums/            (TenantStatus, SubscriptionStatus, OrderStatus, DiscountType, InventoryTxnType …)
│   │   ├── Models/
│   │   │   ├── Platform/     (PlatformUser, Tenant, SubscriptionPlan, Subscription, SubscriptionPayment, SubscriptionHistory, AppRelease)
│   │   │   └── Tenant/       (User, Product, ProductCategory, ProductBarcode, Customer, Order, OrderItem, InventoryTransaction, Invoice, PaymentRecord, TenantSetting, ActivityLog)
│   │   ├── Tenancy/          (TenantContext, BelongsToTenant trait, TenantScope)
│   │   ├── Services/         (PricingService, OrderService, InventoryService, SubscriptionService, TenantAccessService, InvoiceService, NumberSequenceService, PlanLimitService)
│   │   ├── Http/
│   │   │   ├── Controllers/Api/V1/
│   │   │   ├── Requests/Api/V1/
│   │   │   ├── Resources/Api/V1/
│   │   │   └── Middleware/   (ResolveTenant, EnsureTenantAccess, EnsurePlatformUser)
│   │   ├── Policies/
│   │   ├── Exports/          (OrdersExport — 2 sheets)
│   │   └── Filament/
│   │       ├── Admin/        (Super Admin panel resources/pages/widgets)
│   │       └── Business/     (Business panel resources/pages/widgets)
│   ├── database/{migrations,seeders,factories}
│   ├── routes/{api.php,web.php,console.php}
│   └── tests/{Feature,Unit}  (TenantIsolation/, Subscription/, Orders/, Auth/ …)
└── mobile/                   ← Flutter app (feature-first)
    └── lib/
        ├── core/             (config/env, api_client (dio), secure_storage, errors, theme, widgets)
        ├── features/
        │   ├── auth/         {data, domain, presentation}
        │   ├── dashboard/
        │   ├── products/     (search, barcode scan)
        │   ├── cart/
        │   ├── customers/
        │   └── orders/       (summary, confirmation, history)
        └── main_{dev,prod}.dart
```

> **Note on `readme.md`:** §16 says `README.md` should hold the project overview and setup. Windows file names are case-insensitive, so `readme.md` and `README.md` are the same file. Proposal: move the current master prompt to `docs/master-specification.md` and write a fresh `README.md`. **I have not done this.** It is waiting for your approval.

---

## 4. Backend Layering (Laravel)

| Layer | Responsibility |
|---|---|
| Routes / Filament Resources | Entry points only |
| Middleware | Auth, tenant resolution, subscription/access gate, API versioning |
| Form Requests | Input validation (shape, types, existence *within tenant*) |
| Policies + Permissions | Who may do what (spatie permissions, tenant-scoped roles) |
| Controllers | Thin: validate → call service → return API Resource |
| Services / Actions | All business rules: pricing, order placement, stock, subscriptions |
| Models + `BelongsToTenant` | Relationships; automatic `tenant_id` scoping and assignment |
| API Resources | Consistent JSON envelope |

### Standard API response envelope
```json
{ "success": true, "message": "Order created", "data": { }, "meta": { "pagination": { } } }
{ "success": false, "message": "Subscription expired", "error_code": "SUBSCRIPTION_EXPIRED", "errors": { } }
```
Stable `error_code` values (`TENANT_SUSPENDED`, `SUBSCRIPTION_EXPIRED`, `SUBSCRIPTION_PENDING_PAYMENT`, `PLAN_LIMIT_REACHED`, `INSUFFICIENT_STOCK`, `INVALID_DISCOUNT`, `TOKEN_EXPIRED` …) let the APK show the right screen.

---

## 5. Currency, Tax & Pricing (approved 2026-12-01)

### Currency
- **One currency per business**, stored on `tenants.currency_code` (ISO 4217, e.g. INR, USD, AED, KWD).
- The Super Admin picks it when creating the business. The owner can change it in **first-time setup** until the first order exists. After that it is locked, because historical money must never change meaning.
- The currency list comes from a config file (ISO code, symbol, minor units), so no table is needed.
- Money columns are `DECIMAL(15,3)`. Values are rounded to the **currency's minor units**: 2 for INR/USD, 0 for JPY, 3 for KWD/OMR/BHD.
- Each order stores `currency_code` as a snapshot.
- Subscription plan prices use one **platform currency** (a platform setting, default INR).

### Tax modes (tenant setting `tax_mode`)
| Mode | Behaviour |
|---|---|
| `none` | No tax lines |
| `standard` | Per-product tax rates from the tenant's `tax_rates` table (e.g. "VAT 5%", "Sales Tax 8%"). One tax line per rate on the invoice. Tax label is configurable. |
| `gst_india` | Per-product GST rates (0/5/12/18/28 or custom). Business GSTIN + state. Same state as the customer (or walk-in) → **CGST + SGST** (half each). Different state → **IGST**. |

The tenant setting `prices_include_tax` (default **false**) handles MRP-style tax-inclusive pricing.

### Calculation order
One `PricingService` is used by the quote endpoint, order placement, returns and invoices. The client's totals are **ignored**. All arithmetic uses `brick/math` BigDecimal, never floats.

1. `line_gross = round(unit_price × quantity)`. Quantity is a decimal (up to 3 places) for kg/litre units.
2. Line discount: percentage `0 ≤ pct ≤ max_line_discount_pct`, or fixed `0 ≤ amt ≤ line_gross`.
3. `line_net = line_gross − line_discount`, and `subtotal = Σ line_net`.
4. Order discount on `subtotal` (percentage ≤ max_order_discount_pct; fixed ≤ subtotal). It is **allocated to lines in proportion to `line_net`**; any rounding remainder goes to the largest line. This is the standard GST/VAT treatment: a discount before tax reduces taxable value.
5. Per line, `amount = line_net − allocated_order_discount`:
   - exclusive: `taxable = amount`, `tax = round(amount × rate / 100)`
   - inclusive: `tax = round(amount × rate / (100 + rate))`, `taxable = amount − tax`
   - gst_india split: `cgst = round(tax / 2)`, `sgst = tax − cgst`, or `igst = tax`
6. `taxable_total = Σ taxable`, `tax_total = Σ tax`, `grand_total = taxable_total + tax_total`.
7. Optional `round_off` to the nearest whole currency unit (tenant setting). The difference is stored in `orders.round_off`.
8. Validate: no negative values, and the total is ≥ 0.

Rounding: **half-up to the currency's minor units, at line level and again on each total**. Every input, rate and output is stored on the order and its items, so invoices and returns can always be reproduced exactly.

---

## 6. Order Placement & Concurrency

`OrderService::place()` inside `DB::transaction()`:
1. Load the cart's products with `SELECT … FOR UPDATE` **ordered by id** (consistent lock order avoids deadlocks), filtered by the current tenant.
2. Validate: each product is active and belongs to the tenant, the customer belongs to the tenant, `stock ≥ qty`.
3. Run `PricingService` on the locked rows.
4. Get the next order number from `tenant_sequences` (row lock) → e.g. `ORD-2026-000123`.
5. Insert the order (with a customer snapshot) and order_items (name/SKU/price snapshots).
6. Insert one `inventory_transactions` row per item (`sale`, negative qty).
7. Update the cached `products.stock` balance.
8. Commit, or roll everything back on any exception.

The ledger is the **source of truth**. `products.stock` is a cache that is updated only by `InventoryService` within the same transaction. An `inventory:reconcile` command compares the two (Stage 3).

The APK sends an `Idempotency-Key` header with order submission, so a retry after a network failure cannot create duplicate orders.

### Order statuses & customer payments (approved)
- `order_status`: `confirmed` → `partially_returned` → `returned`, or `confirmed` → `cancelled` (only allowed when there are no returns; restores all stock).
- **Partial returns:** `ReturnService` creates a `sales_return` with items. Each returned quantity must be ≤ sold − already returned. The refund value is computed from the line's stored net, allocated discount and tax, pro rata. A `restock` flag per item writes `sales_return` ledger entries (damaged goods are not restocked).
- **Payments:** an order can have several `payment_records` (split payments), recorded at order time or later.

  | Method | Required reference fields |
  |---|---|
  | Cash | none (optional note) |
  | Cheque | cheque number, bank name, cheque date |
  | Online (UPI / Card / Bank transfer / Other) | transaction / reference number |

- Refunds for returns are `payment_records` with `type = refund`, using the same method and reference rules.
- `payment_status` is derived: `unpaid`, `partially_paid` or `paid` (net paid vs grand total minus returns).

---

## 7. Dependencies (proposed — each with purpose)

### Backend (Composer)
| Package | Purpose |
|---|---|
| `laravel/framework` (latest stable, pinned at install) | Core |
| `laravel/sanctum` | Token auth for the APK (expiring personal access tokens) |
| `filament/filament` (latest stable, pinned at install) | Admin + Business panels, tables, forms, widgets |
| `spatie/laravel-permission` (teams mode, team = tenant) | Tenant-scoped roles and permissions |
| `barryvdh/laravel-dompdf` | Invoice PDFs (pure PHP, no binaries on the VPS) |
| `maatwebsite/excel` | Two-sheet order Excel export |
| `brick/math` (ships with Laravel) | Exact decimal arithmetic in PricingService |
| `pestphp/pest` (dev) | Automated tests |
| `spatie/laravel-backup` (Stage 3) | DB + storage backups |

### Mobile (pub)
| Package | Purpose |
|---|---|
| `flutter_riverpod` | State management (one consistent approach) |
| `dio` | HTTP client with interceptors (token, 401 handling, retry) |
| `flutter_secure_storage` | Encrypted token storage (Android Keystore) |
| `mobile_scanner` | Barcode + QR scanning (CameraX / ML Kit) |
| `go_router` | Navigation and auth redirects |
| `freezed` + `json_serializable` | Immutable models / JSON |
| `intl` | Currency and date formatting |
| `cached_network_image` | Product images |

No Redis, Elasticsearch, Kubernetes or payment gateway.
