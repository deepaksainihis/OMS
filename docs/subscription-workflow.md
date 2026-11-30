# Subscription Workflow

Status: **Stage 0 — approved with decisions (2026-12-01)**

## States

```mermaid
stateDiagram-v2
    [*] --> pending_payment : Super Admin creates business / assigns plan
    pending_payment --> active : payment approved (start now)
    pending_payment --> cancelled : cancelled
    active --> grace : now ≥ end_date (grace_days > 0)
    active --> expired : now ≥ end_date (grace_days = 0)
    grace --> expired : now ≥ end_date + grace_days
    grace --> active : renewal payment approved
    active --> suspended : subscription suspended by Super Admin
    suspended --> active : reactivated (end_date unchanged unless extended)
    expired --> active : renewal payment approved
    active --> active : extend (end_date += N days)
    active --> cancelled : cancelled
    note right of active
      Renewal before expiry creates a NEW subscription
      (pending_payment → scheduled) that starts at the
      current end_date, so paid days are never lost.
    end note
```

Tenant status is **separate**: `pending` → `active` ↔ `suspended`. A manual tenant suspension blocks access even with a valid subscription, and the UI and API show *"Business suspended"* distinctly from *"Subscription expired"*.

## Lifecycle
1. Super Admin creates a business → `tenants(pending)` + owner user + `subscriptions(pending_payment)` + history row.
2. Super Admin records a payment → `subscription_payments(pending)`.
3. An authorised Super Admin approves → payment `approved`; subscription `active`, `start_date = now`, `end_date = start + 30 / 365 days` (from the plan's cycle); tenant `active`. All three updates happen in one DB transaction, with history rows written.
4. Expiry: the daily scheduler marks `active` subscriptions past `end_date` as `expired`. `TenantAccessService` *also* checks `end_date` on every request, so access ends on time even if the scheduler is late.
5. Renewal: a new subscription + payment → on approval, `active` immediately (if expired) or `scheduled` (if the current one is still running; it is activated when the old one ends).
6. Upgrade/downgrade: (proposal) takes effect on the next approved period. A downgrade is refused if current usage exceeds the new plan's limits (the owner must deactivate products/employees first).

## Grace period (approved — admin-manageable)
- `platform_settings.default_grace_days` (e.g. 7) is the platform default. The Super Admin can override it per business (`tenants.grace_days`, `0` = none). Both are editable in the Super Admin portal, and changes are logged.
- During **grace**, the business keeps working normally. The Business Portal and APK show a countdown banner: *"Subscription expired on … — access stops in N days"*.
- Renewal during grace: the new period starts from the **old end_date** (market standard, so grace days are not free days). A renewal after full expiry starts on the approval date.
- Grace never applies to a **manual suspension**. Suspension blocks access immediately.

## What expiry blocks (after grace ends)
Order creation, product create/update, inventory operations, employee management and all other protected writes. **Still allowed:** owner login to the Business Portal, read-only subscription page, payment history and renewal information. The APK shows a "Subscription expired — contact your business owner" screen. Data is never deleted.

## Plan limits
`PlanLimitService` checks `product_limit` / `employee_limit` from the **active subscription's plan snapshot** before creating products or employees (count of active, non-deleted records). Feature flags (`excel_export`, `product_import`, `invoice`, `inventory`, `guest_mode`) gate both the UI actions and the API endpoints.
