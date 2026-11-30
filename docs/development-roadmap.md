# Development Roadmap

Status: **Stage 0 — approved with decisions (2026-12-01)**

| Stage | Scope | Gate |
|---|---|---|
| 0 | Discovery, architecture, DB design, plan (this document set) | Your approval |
| 1 | Functional demo of the full lifecycle (two demo businesses) | Your review of the demo |
| 2 | Real backend: full rules, permissions, PDF/Excel, Flutter on the real API, automated tests | Acceptance criteria in spec §10 |
| 3 | Production readiness: security review, scheduler, backups, deployment, signing, docs | Production smoke tests |

---

## Stage 1 — Recommended approach (decision needed)

The portals are Filament, which is server-rendered and model-driven. A "mock-data" Filament demo would be throwaway work. **Recommendation:**

- **Portals:** build on the real Laravel + Filament skeleton with real migrations, and fill it with a `DemoSeeder` (two businesses). Lifecycle actions (create business, record/approve payment, suspend, renew) work end-to-end through simple first-pass services. A visible **"DEMO" badge** is shown, and no feature is called production-ready. Stage 2 then hardens the same code (full validation, concurrency locks, complete permissions, PDF/Excel, the full test suite) instead of rewriting it.
- **APK:** Flutter app with a **repository interface** and two implementations: `MockRepository` (in-memory demo data, works offline for the demo) and `ApiRepository` (filled in during Stage 2). A dev-menu switch selects between them.

This follows the spec's intent (demo first, no production claims) while avoiding a rewrite. *If you prefer a pure static/mock demo instead, say so.*

## Stage 1 Checklist

### 1A. Foundation
- [ ] `git init`, `.gitignore` (exclude `.env`, keystores, `vendor`, `build`)
- [ ] Laravel project in `backend/`, MySQL connection, timezone/locale config
- [ ] Install Filament; create `admin` panel (`/admin`, platform guard) and `business` panel (`/business`, web guard)
- [ ] Shared theme (colours, logo, typography) and a "DEMO" badge
- [ ] Core migrations (all tables in `database-design.md`, including tax_rates, sales_returns, platform_settings)
- [ ] Config: ISO currency list (symbol, minor units), units list (allows_decimal)
- [ ] `BelongsToTenant` trait + `TenantScope` + `TenantContext` (first version)
- [ ] `PlatformSeeder` + `DemoSeeder` (Business A "Sharma Electronics", Business B "Green Grocers", with products, customers, employees and orders)

### 1B. Super Admin Portal (demo)
- [ ] Login
- [ ] Dashboard widgets (business counts by status, pending payments, active/expired subscriptions, monthly/yearly revenue)
- [ ] Businesses: list, create (registration form → tenant + owner + pending subscription), view (tabs: details, employees, subscription, activity), edit, suspend/reactivate
- [ ] Plans: list, create/edit, activate/deactivate, businesses per plan
- [ ] Subscriptions: assign, renew, extend, upgrade/downgrade, history
- [ ] Payments: pending list, record payment, approve/reject (with confirmation modal)
- [ ] Platform settings: default grace days, platform currency/timezone; per-business grace override and currency on the business form

### 1C. Business Portal (demo)
- [ ] Login (owner/manager)
- [ ] Dashboard (counts, today/month sales, low stock, recent orders, inventory summary)
- [ ] Categories CRUD, Products CRUD (with barcodes, image, search/filter)
- [ ] Customers CRUD + order history
- [ ] Employees: create/edit, roles, activate/deactivate, reset password
- [ ] Orders list + detail (filters by date/customer/employee)
- [ ] Inventory overview + movement history + low-stock list
- [ ] Subscription info page (plan, dates, status, payments, renewals)
- [ ] APK download page
- [ ] First-time setup wizard (currency, tax mode, tax ID/state, tax rates, units)
- [ ] Settings: tax rates, discount limits, guest mode + PIN, round-off, invoice details
- [ ] Order detail: payments list, record payment, partial return (demo)
- [ ] Blocked state screens: "Business suspended" vs "Subscription expired", plus the grace-period banner

### 1D. Android APK (demo, mock repository)
- [ ] Project setup (Riverpod, go_router, dio, theme, env flavours)
- [ ] Login (business code + login + password), guest login (if enabled)
- [ ] Dashboard
- [ ] Product search + barcode/QR scan (real camera scanning against demo data)
- [ ] Product detail / quantity selector → cart
- [ ] Cart with line discounts, order discount, totals
- [ ] Customer select/search/add/walk-in
- [ ] Decimal quantity input for kg/litre items; currency formatting per business
- [ ] Payment step: cash / cheque / online with reference fields, split payments
- [ ] Order summary (tax breakdown) → confirmation → success (order number)
- [ ] Order history + detail
- [ ] Loading / empty / error / offline / session-expired states

### 1E. Demo lifecycle walkthrough
- [ ] Scripted run of the 13 lifecycle steps in spec §10, documented in `docs/progress.md`

---

## Screen Inventory & Navigation

### Super Admin Portal (`/admin`)
```
Login
└── Sidebar
    ├── Dashboard
    ├── Businesses ── List → Create · View [Overview | Employees | Subscription | Payments | Activity] → Edit
    │                 Actions: Suspend · Reactivate · Assign plan
    ├── Subscriptions ── List (filter by status) → View [History] · Actions: Renew · Extend · Change plan · Suspend · Cancel
    ├── Payments ── Pending | All → Record payment (modal) · Approve / Reject (confirm)
    ├── Plans ── List → Create / Edit · Businesses on plan
    ├── App Releases ── Upload APK / version
    └── Platform Users (super admin only)
```

### Business Portal (`/business`)
```
Login
└── Sidebar (items shown by permission)
    ├── Dashboard
    ├── Catalog ── Products (List/Create/Edit/View + barcodes) · Categories
    ├── Customers ── List → View (order history) · Create/Edit
    ├── Orders ── List (filters) → View (items, discounts, payments) · Export Excel* · Invoice PDF*
    ├── Inventory ── Stock overview · Adjust stock (modal) · Movement history · Low stock
    ├── Employees ── List → Create/Edit · Reset password · Activate/Deactivate · Roles & permissions
    ├── Subscription ── Current plan · Payment history · Renewal history
    ├── Download App
    └── Settings (tax, discount limits, guest mode, invoice details)
* real PDF/Excel in Stage 2
```

### Android APK
```
Splash (token check) ─┬─> Login ──> (Guest login)
                      └─> Home (bottom nav)
                           ├── Dashboard ── quick "New Order"
                           ├── New Order: Product search ⇄ Scan → Product → Cart → Customer → Summary → Confirmation
                           ├── Orders: History → Order detail
                           └── Profile: user/business info · Logout
Global: Session-expired → Login · Subscription-blocked screen · Offline banner
```

---

## Technical Risks

| # | Risk | Mitigation |
|---|---|---|
| 1 | Local PHP 8.2 / MariaDB 10.4 differ from production PHP 8.3 / MySQL 8 | Install PHP 8.3 + MySQL 8 locally before Stage 1 (or accept MariaDB for Stage 1 only and run tests on MySQL 8 in Stage 2) |
| 2 | Filament needs the `intl` extension, which is currently disabled | Enable it in `php.ini` |
| 3 | Flutter/JDK not installed, so no APK builds | Install the Flutter SDK + JDK 17 (Android Studio) |
| 4 | Tenant leakage via unscoped queries (raw queries, `withoutGlobalScopes`, Filament relation managers, exports) | Fail-closed scope, architecture tests, two-tenant test matrix |
| 5 | Overselling under concurrency | `SELECT … FOR UPDATE` in a consistent order + transaction; concurrency test |
| 6 | Duplicate orders on mobile network retry | Idempotency key |
| 7 | Ledger and cached stock drifting apart | Only InventoryService writes stock; reconcile command |
| 8 | Spatie permission teams mode + Filament integration subtleties | Set team id in ResolveTenant; covered by tests |
| 9 | dompdf limitations with complex layouts / Indian-language fonts | Keep the invoice template simple; bundle a Unicode font |
| 10 | Plan edits affecting existing subscribers | `plan_snapshot` on subscriptions |
| 11 | Single-VPS failure | Daily off-server backups + restore test (Stage 3) |

---

## Decisions (confirmed 2026-12-01)

| # | Topic | Decision |
|---|---|---|
| 1 | Stage 1 approach | Real Laravel/Filament skeleton + demo seed data + mock-repository APK (recommended) |
| 2 | Local environment | Install PHP 8.3 + MySQL 8 + Flutter + JDK 17 (recommended); enable `intl` |
| 3 | Login | Business code + mobile/email/username + password; identifiers unique per business |
| 4 | Tax & currency | Tax modes `none` / `standard` (per-product rates) / `gst_india` (CGST+SGST / IGST). **Multi-currency: one currency per business**, chosen by the Super Admin at creation or by the owner in first-time setup, then locked after the first order |
| 5 | Quantities | Decimal (kg/litre), 3 places; whole-unit products reject fractions |
| 6 | Numbering | `ORD-/INV-/RET-YYYY-NNNNNN` per business, restarting each **calendar year** |
| 7 | Orders & payments | Statuses confirmed / partially_returned / returned / cancelled. **Partial returns allowed.** Payments recorded with cash, cheque (no./bank/date) or online (channel + reference); split payments allowed; refunds recorded the same way |
| 8 | Guest mode | Shared guest account + PIN per business, for staff without mobile/email; guest name typed per order; create orders only |
| 9 | Forgot password | Owner/manager resets from the portal |
| 10 | Expiry | Grace period: platform default + per-business override, both managed by the Super Admin |
| 11 | Domain | One domain: `/admin`, `/business`, `/api/v1` |
| 12 | Repository | `git init`; master prompt moved to `docs/master-specification.md`; new `README.md` |

<details><summary>Original open-decision list (archived)</summary>

## Open Decisions

1. **Stage 1 approach:** real Laravel/Filament skeleton + demo seed data + mock-repository APK (recommended), or a purely static mock?
2. **Local environment:** may I recommend installing PHP 8.3 + MySQL 8 + Flutter + JDK? Or should Stage 1 run on the current XAMPP (PHP 8.2 / MariaDB 10.4)? (Note: Filament still needs `intl` enabled.)
3. **Login identity:** Business Code + mobile/email/username + password (recommended; identifiers unique per business). Or should identifiers be globally unique, with no business code?
4. **Tax:** No tax / one tax rate per business (tax-exclusive) / per-product GST rates (CGST/SGST/IGST split on invoices)? Currency = INR only?
5. **Quantities:** whole units only, or decimals (kg/litre)?
6. **Order & invoice numbering:** proposed `ORD-2026-000001` / `INV-2026-000001` per business, reset yearly (calendar year or Indian financial year Apr–Mar?).
7. **Order statuses & payments:** proposed statuses `confirmed`, `cancelled`, `returned` (partial returns?). Does the employee record customer payment (cash/UPI) at order time (payment_status `paid` / `unpaid` / `partial`)?
8. **Guest mode:** is a guest device account with a PIN (my proposal) acceptable? What may a guest do: create orders only?
9. **Forgot password:** no email/SMS service is specified. Proposal: the APK shows "Ask your business owner", who resets it from the portal. Owner reset via email (needs SMTP)?
10. **Expiry grace period:** block immediately at `end_date`, or N days' grace?
11. **Domain layout:** one domain with `/admin`, `/business`, `/api` (recommended), or subdomains?
12. **Repository:** may I run `git init` and move the master prompt to `docs/master-specification.md` (so `README.md` can become the project overview)?

</details>
