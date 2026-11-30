# Tenant Isolation Design

Status: **Stage 0 proposal — awaiting approval** (2026-12-01)

## Principle
The tenant is **always derived from the authenticated user's database record**. It is never taken from request parameters, headers, the URL or client storage. A `tenant_id` sent by a client is ignored, and is stripped from mass-assignable fields.

## Request pipeline
```
auth (sanctum | web | platform)
  → ResolveTenant        : user = auth()->user(); tenant = Tenant::find(user.tenant_id)
                           → TenantContext::set(tenant)   (request-scoped singleton)
  → EnsureTenantAccess   : TenantAccessService::check(tenant, user)
                           tenant exists · tenant.status = active (not suspended)
                           · current subscription active & approved & now < end_date
                           · user.status = active
                           → otherwise 403 with error_code
  → permission / Policy  : user can(<permission>) within team = tenant
  → controller / Filament resource
```

## Enforcement layers (defence in depth)
1. **`BelongsToTenant` trait + `TenantScope` global scope** on every tenant model: adds `WHERE tenant_id = ?` to every query and sets `tenant_id` automatically on create. When **no tenant context is set** in a tenant request, the scope **fails closed** (throws) instead of returning all rows.
2. **Route model binding** resolves through the scoped query, so `/orders/{id}` for another tenant's order returns **404** (no existence leak).
3. **Validation rules** use tenant-scoped `exists` (e.g. `product_id` must exist *in this tenant*), and the same for customer_id, category_id and barcode lookups.
4. **Policies** check `$model->tenant_id === TenantContext::id()` as a second guard.
5. **Exports / PDFs / files**: built only from scoped queries. Invoice files are stored under `storage/app/private/tenants/{tenant_id}/…` and served through an authorised controller, never as public URLs.
6. **Filament Business Panel**: resources query through scoped models. Navigation and authorisation use permissions.
7. **Super Admin** uses a separate guard and panel. Platform code that must cross tenants calls `Model::withoutGlobalScope(TenantScope::class)` explicitly, and only inside `App\Filament\Admin` / platform services (enforced by an architecture test).

## Implementation (Stage 1A)
| Piece | File |
|---|---|
| Request-scoped context (`set`, `bypass`, `runAs`, platform mode) | `backend/app/Tenancy/TenantContext.php` |
| Fail-closed global scope | `backend/app/Tenancy/TenantScope.php` |
| Model trait (stamp tenant_id, block cross-tenant writes / tenant_id changes) | `backend/app/Tenancy/BelongsToTenant.php` |
| Auth lookups before the tenant is known (session user / API token owner) | `backend/app/Tenancy/TenantUserProvider.php`, `backend/app/Models/PersonalAccessToken.php` |
| Tenant from the logged-in user | `backend/app/Http/Middleware/ResolveTenant.php` (persistent for Livewire) |
| Super Admin platform mode | `backend/app/Http/Middleware/EnterPlatformContext.php` |
| Tenant-bound login | `backend/app/Filament/Business/Pages/Auth/Login.php` |

Mass assignment: `tenant_id` is never fillable. Order, ledger, payment and invoice models allow no mass assignment at all (`$guarded = ['*']`).

## Login & tenant identification (approved)
Usernames/emails/mobiles are unique **per tenant**, so login = **Business Code + (mobile | email | username) + password**. Email and mobile are optional, so an employee can have a username only. The APK remembers the business code after the first login (not a security mechanism: the server still resolves the tenant from the user record).

## Guest mode (approved)
Purpose: people who have no mobile, email or personal account can still enter orders directly.
- The owner enables guest mode (setting, plan feature `guest_mode`) and the system creates one **guest account** per business (`users.is_guest = true`) with a **PIN** that the owner sets and can change.
- APK: "Guest login" = business code + guest PIN. Before each order, the guest types their name (`orders.guest_name`), so orders remain traceable.
- Permissions (fixed `guest` role): search products, scan barcodes, use the cart, select or add walk-in customers, **create orders**, record payment, and view orders created by the guest account today. No returns, cancellations, discounts above the guest limit, reports or settings.
- It is still a real authenticated, tenant-bound token. There is no anonymous access. Guest tokens expire at the end of the day. PIN attempts are rate-limited and lock out after repeated failures.
- **Forgot password (approved):** the APK shows "Contact your business owner". The owner or a manager resets the password from the portal, and every reset is logged in `activity_logs`.

## Tests (Stage 2, mandatory)
Two seeded tenants (A, B) and the matrix: view / update / delete / search / filter / export / PDF / barcode lookup / nested resources / order detail. Plus tampered `tenant_id` in body, query and headers. All must return 404/403 and never B's data.
