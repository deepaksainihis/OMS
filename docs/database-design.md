# Database Design

Status: **Stage 0 — approved with decisions (2026-12-01)**
Engine: MySQL 8, InnoDB, `utf8mb4_unicode_ci`. One shared database. All timestamps stored in **UTC**. Display timezone is a platform setting (default `Asia/Kolkata`) with an optional per-tenant override.

---

## 1. ER Diagram

```mermaid
erDiagram
    %% ---------- Platform level ----------
    PLATFORM_USERS ||--o{ SUBSCRIPTIONS : "approves"
    PLATFORM_USERS ||--o{ SUBSCRIPTION_PAYMENTS : "records/approves"
    SUBSCRIPTION_PLANS ||--o{ SUBSCRIPTIONS : "assigned in"
    TENANTS ||--o{ SUBSCRIPTIONS : has
    SUBSCRIPTIONS ||--o{ SUBSCRIPTION_PAYMENTS : "paid by"
    SUBSCRIPTIONS ||--o{ SUBSCRIPTION_HISTORY : "audited by"
    TENANTS ||--o{ SUBSCRIPTION_HISTORY : ""

    %% ---------- Tenant level ----------
    TENANTS ||--o{ USERS : employs
    TENANTS ||--o{ TENANT_SETTINGS : configures
    TENANTS ||--o{ TENANT_SEQUENCES : numbers
    TENANTS ||--o{ PRODUCT_CATEGORIES : owns
    TENANTS ||--o{ PRODUCTS : owns
    TENANTS ||--o{ CUSTOMERS : owns
    TENANTS ||--o{ ORDERS : owns
    TENANTS ||--o{ ACTIVITY_LOGS : logs

    PRODUCT_CATEGORIES ||--o{ PRODUCTS : groups
    PRODUCTS ||--o{ PRODUCT_BARCODES : "identified by"
    PRODUCTS ||--o{ INVENTORY_TRANSACTIONS : "ledger"
    PRODUCTS ||--o{ ORDER_ITEMS : "sold as"
    CUSTOMERS ||--o{ ORDERS : places
    USERS ||--o{ ORDERS : "created_by"
    USERS ||--o{ INVENTORY_TRANSACTIONS : "created_by"
    ORDERS ||--|{ ORDER_ITEMS : contains
    ORDERS ||--o| INVOICES : "invoiced as"
    ORDERS ||--o{ PAYMENT_RECORDS : "paid by"
    TENANTS ||--o{ TAX_RATES : defines
    TAX_RATES ||--o{ PRODUCTS : "taxes"
    ORDERS ||--o{ SALES_RETURNS : "returned via"
    SALES_RETURNS ||--|{ SALES_RETURN_ITEMS : contains
    ORDER_ITEMS ||--o{ SALES_RETURN_ITEMS : "returned as"
    SALES_RETURNS ||--o{ PAYMENT_RECORDS : "refunded by"

    TENANTS {
        bigint id PK
        varchar business_code UK
        varchar business_name
        varchar owner_name
        varchar email
        varchar mobile
        varchar status "pending|active|suspended"
        text suspension_reason
    }
    PLATFORM_USERS {
        bigint id PK
        varchar email UK
        varchar role "super_admin|admin"
        varchar status
    }
    SUBSCRIPTION_PLANS {
        bigint id PK
        varchar name
        decimal monthly_price
        decimal yearly_price
        json billing_cycle_options
        int product_limit "null = unlimited"
        int employee_limit "null = unlimited"
        json features
        varchar status
    }
    SUBSCRIPTIONS {
        bigint id PK
        bigint tenant_id FK
        bigint plan_id FK
        varchar billing_cycle "monthly|yearly"
        datetime start_date
        datetime end_date
        varchar status
        json plan_snapshot
        bigint approved_by FK
    }
    SUBSCRIPTION_PAYMENTS {
        bigint id PK
        bigint tenant_id FK
        bigint subscription_id FK
        decimal amount
        varchar payment_method
        varchar status "pending|approved|rejected"
        bigint recorded_by FK
        bigint approved_by FK
    }
    SUBSCRIPTION_HISTORY {
        bigint id PK
        bigint tenant_id FK
        bigint subscription_id FK
        varchar action
        json old_values
        json new_values
        bigint performed_by FK
    }
    USERS {
        bigint id PK
        bigint tenant_id FK
        varchar username
        varchar email
        varchar mobile
        varchar status
        boolean is_owner
    }
    PRODUCTS {
        bigint id PK
        bigint tenant_id FK
        bigint category_id FK
        varchar sku
        decimal cost_price
        decimal selling_price
        decimal stock "cached balance"
        decimal minimum_stock
        varchar status
    }
    PRODUCT_BARCODES {
        bigint id PK
        bigint tenant_id FK
        bigint product_id FK
        varchar barcode
        varchar barcode_type
    }
    CUSTOMERS {
        bigint id PK
        bigint tenant_id FK
        varchar name
        varchar mobile
        boolean is_walk_in
    }
    ORDERS {
        bigint id PK
        bigint tenant_id FK
        bigint customer_id FK
        varchar order_number
        json customer_snapshot
        decimal subtotal
        decimal discount_amount
        decimal tax_amount
        decimal total_amount
        varchar order_status
        varchar payment_status
        bigint created_by FK
    }
    ORDER_ITEMS {
        bigint id PK
        bigint tenant_id FK
        bigint order_id FK
        bigint product_id FK
        varchar product_name "snapshot"
        varchar sku "snapshot"
        decimal unit_price "snapshot"
        decimal quantity
        decimal line_total
    }
    INVENTORY_TRANSACTIONS {
        bigint id PK
        bigint tenant_id FK
        bigint product_id FK
        varchar transaction_type
        decimal quantity "signed"
        decimal balance_after
        varchar reference_type
        bigint reference_id
    }
    INVOICES {
        bigint id PK
        bigint tenant_id FK
        bigint order_id FK
        varchar invoice_number
        json business_snapshot
        varchar file_path
    }
    PAYMENT_RECORDS {
        bigint id PK
        bigint tenant_id FK
        bigint order_id FK
        bigint sales_return_id FK "refunds only"
        varchar type "payment|refund"
        decimal amount
        varchar payment_method "cash|cheque|online"
        varchar online_channel "upi|card|bank_transfer|other"
        varchar reference
        varchar cheque_bank
        date cheque_date
    }
    TAX_RATES {
        bigint id PK
        bigint tenant_id FK
        varchar name
        decimal rate
        varchar status
    }
    SALES_RETURNS {
        bigint id PK
        bigint tenant_id FK
        bigint order_id FK
        varchar return_number
        decimal refund_total
        text reason
        bigint created_by FK
    }
    SALES_RETURN_ITEMS {
        bigint id PK
        bigint tenant_id FK
        bigint sales_return_id FK
        bigint order_item_id FK
        decimal quantity
        decimal taxable_amount
        decimal tax_amount
        decimal refund_amount
        boolean restock
    }
```

> Amounts are `DECIMAL(15,3)` and rounded to the currency's minor units. Quantities are `DECIMAL(12,3)`.

---

## 2. Table Relationship Document

### Platform-level (no tenant scope; Super Admin only)

| Table | Key relationships | Notes / additions vs spec |
|---|---|---|
| `tenants` | 1→N everything tenant-owned | `business_code` globally unique. Status: `pending` (created, unpaid), `active`, `suspended` (manual). **Added** `suspension_reason`, `suspended_at`, soft deletes. Manual suspension lives here, separately from subscription expiry (spec §8). **Added** `currency_code` (ISO 4217; locked after the first order), `tax_mode` (`none`/`standard`/`gst_india`), `tax_id` (GSTIN/VAT no.), `grace_days` (nullable override of the platform default), `setup_completed_at`. |
| `platform_settings` | — | **Added.** Key/value settings: `default_grace_days`, `platform_currency`, `platform_timezone`, invoice/APK info. Super Admin can edit them. |
| `platform_users` | approves payments/subscriptions | **Added** permission `approve_payments` (via role), so "only an authorized Super Admin" approves. |
| `subscription_plans` | 1→N subscriptions | Limits are `NULL` = unlimited. `features` is JSON (`{"inventory":true,"invoice":true,"excel_export":true,"product_import":false,"guest_mode":false}`). |
| `subscriptions` | N→1 tenant, N→1 plan | **Added** `plan_snapshot` JSON (price, limits and features at purchase time, so editing a plan never silently changes existing contracts) and `price`. `start_date`/`end_date` are DATETIME (UTC). Status: `pending_payment`, `scheduled` (approved renewal starting later), `active`, `expired`, `suspended`, `cancelled`. |
| `subscription_payments` | N→1 subscription | **Added** `recorded_by`, `rejection_reason`. Approval requires `approved_by ≠` a tenant user (structurally impossible, because approvers are `platform_users`). |
| `subscription_history` | N→1 subscription | Append-only. Every action: assign, approve, renew, upgrade, downgrade, extend, suspend, cancel, expire. |

### Tenant-level (every row has `tenant_id`, FK → `tenants.id`, indexed)

| Table | Key relationships | Tenant-scoped unique constraints / notes |
|---|---|---|
| `users` | N→1 tenant | `UNIQUE(tenant_id, username)`, `UNIQUE(tenant_id, email)`, `UNIQUE(tenant_id, mobile)`. Email and mobile are **nullable**: an employee may have only a username. **Added** `is_owner`, `is_guest`, `pin` (hashed, guest accounts only), `last_login_at`, soft deletes. |
| `tenant_settings` | N→1 tenant | `UNIQUE(tenant_id, setting_key)`. Keys: tax_rate, currency, timezone, guest_mode, max discount %, invoice footer… |
| `product_categories` | 1→N products | `UNIQUE(tenant_id, name)`; delete blocked if products exist. |
| `products` | N→1 category, N→1 tax_rate | `UNIQUE(tenant_id, sku)`, `INDEX(tenant_id, name)`, `INDEX(tenant_id, status)`. `stock` is a **cached** balance (DECIMAL(12,3)). **Added** `unit` (`pcs`, `kg`, `g`, `l`, `ml`, `m`, `box` …; config list with an `allows_decimal` flag per unit), `tax_rate_id` (nullable), `hsn_code` (GST). Soft deletes. |
| `tax_rates` | 1→N products | **Added.** Per-tenant tax rates (`UNIQUE(tenant_id, name)`). Used by both the `standard` and `gst_india` modes. |
| `product_barcodes` | N→1 product | `UNIQUE(tenant_id, barcode)`. Lets one product have several barcodes/QR codes. The spec's "Barcode/QR" product fields are stored here. |
| `customers` | 1→N orders | `INDEX(tenant_id, mobile)`. One `is_walk_in = true` system customer per tenant. **Added** `state`, `tax_id` (customer GSTIN, optional) for the CGST/SGST vs IGST decision. |
| `orders` | N→1 customer, N→1 user(created_by) | `UNIQUE(tenant_id, order_number)`, `INDEX(tenant_id, created_at)`, `INDEX(tenant_id, customer_id)`, `INDEX(tenant_id, created_by)`. **Added** `currency_code`, `tax_mode`, `prices_include_tax`, `customer_snapshot`, `taxable_total`, `cgst_total`/`sgst_total`/`igst_total`, `round_off`, `paid_total`, `refunded_total`, `guest_name` (typed in by a guest-mode user), `notes`, `cancelled_at/by`, `cancellation_reason`, `idempotency_key` (`UNIQUE(tenant_id, idempotency_key)`). Statuses: `confirmed`, `partially_returned`, `returned`, `cancelled`. Payment status: `unpaid`, `partially_paid`, `paid`. |
| `order_items` | N→1 order, N→1 product | Snapshots: product_name, sku, unit, hsn_code, unit_price, quantity (decimal), discount inputs, `order_discount_share`, `tax_name`, `tax_rate`, `taxable_amount`, `tax_amount` (+ cgst/sgst/igst), line_total, `returned_quantity`. **Never re-priced after placement.** |
| `sales_returns` / `sales_return_items` | N→1 order / N→1 order_item | **Added** for partial returns. `UNIQUE(tenant_id, return_number)` (`RET-2026-000001`). Item quantity ≤ sold − already returned (checked under row lock). The refund is computed pro rata from the stored line values. Append-only. |
| `inventory_transactions` | N→1 product | Append-only ledger. Types: `opening`, `addition`, `deduction`, `sale`, `sale_cancellation`, `sales_return`, `adjustment`. **Added** `balance_after` for fast history display and reconciliation. `INDEX(tenant_id, product_id, created_at)`. |
| `invoices` | 1↔1 order | `UNIQUE(tenant_id, invoice_number)`, `UNIQUE(order_id)`. **Added** `business_snapshot`, `customer_snapshot` JSON, so the PDF can be regenerated identically later. |
| `payment_records` | N→1 order, N→1 sales_return (refunds) | Customer payments **and refunds**. Several per order (split payment). Method: `cash`, `cheque` (cheque no., bank, date required), `online` (channel UPI/card/bank transfer/other + transaction reference required). Validated in a Form Request. Append-only: corrections are made with reversing entries. |
| `activity_logs` | N→1 tenant (nullable), user | `tenant_id` **nullable** so platform actions can be logged too. **Added** `actor_type` (platform/tenant), `ip_address`. |

### Supporting tables (added — justification)

| Table | Why it is needed |
|---|---|
| `tenant_sequences` (`tenant_id, key, year, next_value`) | Gap-safe, race-free per-tenant order, invoice and return numbers using a row lock. Avoids `MAX()+1` races. Restarts each **calendar year** (`ORD-2026-000001`, `INV-2026-000001`, `RET-2026-000001`). |
| `app_releases` (platform) | Stores APK versions/files for the Business Portal "APK download" screen and the APK's update check. |
| `roles`, `permissions`, `model_has_roles`, `model_has_permissions`, `role_has_permissions` | spatie/laravel-permission in **teams mode** (`team_id = tenant_id`), so each tenant's roles are isolated. |
| `personal_access_tokens` | Sanctum API tokens for the APK (with expiry). |
| `password_reset_tokens`, `sessions`, `cache`, `jobs`, `failed_jobs` | Laravel defaults (database drivers; no Redis). |

## 3. Database Rules Applied
- All money: `DECIMAL(15,3)`, rounded to the currency's minor units. Quantities/stock: `DECIMAL(12,3)` (kg/litre approved). Units such as `pcs` reject fractional quantities.
- FKs everywhere. `ON DELETE RESTRICT` for financial/inventory references; nothing cascades into history.
- Soft deletes on tenants, users, products, categories and customers. **Never** on orders, order_items, ledger, payments or subscription history: those are append-only or status-changed only.
- A composite index starts with `tenant_id` on every tenant table.
- Order confirmation and stock changes always run inside DB transactions with row locks.
- Migrations and seeders: `PlatformSeeder` (super admin, plans), `DemoSeeder` (two demo businesses, clearly flagged and only run in the `local`/`demo` environment).
