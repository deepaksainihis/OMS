# API Structure (Proposal)

Status: **Stage 0 proposal — awaiting approval** (2026-12-01)

Base: `https://<domain>/api/v1` · JSON · `Authorization: Bearer <sanctum token>`.
Consumer: the Flutter APK. (The Super Admin and Business portals are Filament, server-rendered on session auth, and need no public API.)

Every response uses the envelope from `architecture.md §4`. Lists are paginated (`?page=&per_page=`, max 100).

## Auth
| Method | Endpoint | Notes |
|---|---|---|
| POST | `/auth/login` | `{business_code, login, password, device_name}`. `login` = mobile, email or username. Returns token + user + tenant summary + permissions. Rate-limited. |
| POST | `/auth/guest-login` | `{business_code, guest_pin, device_name}`, only if guest mode is enabled |
| POST | `/auth/logout` | Revokes the current token |
| GET | `/auth/me` | Current user, tenant, permissions, subscription state |
| POST | `/auth/forgot-password` | Proposal: notifies the owner / sends a reset link (see open decisions) |

## Business data (all behind `ResolveTenant` + `EnsureTenantAccess`)
| Method | Endpoint | Permission |
|---|---|---|
| GET | `/dashboard` | today's orders/sales, recent orders (own or all, by permission) |
| GET | `/categories` | `products.view` |
| GET | `/products?search=&category_id=&sku=` | `products.view` |
| GET | `/products/lookup?code=` | barcode/QR/SKU exact match |
| GET | `/products/{id}` | `products.view` |
| GET | `/customers?search=` | `customers.view` |
| POST | `/customers` | `customers.create` |
| POST | `/orders/quote` | Server-side price calculation for cart display (no save) |
| POST | `/orders` | `orders.create` · requires `Idempotency-Key` header |
| GET | `/orders?from=&to=&status=` | `orders.view_own` or `orders.view_all` |
| GET | `/orders/{id}` | same |
| POST | `/orders/{id}/cancel` | `orders.cancel` (restores stock through the ledger; only if no returns) |
| POST | `/orders/{id}/payments` | `payments.create`: cash / cheque (no., bank, date) / online (channel + reference) |
| POST | `/orders/{id}/returns/quote` | `returns.create`: refund preview for the selected items/quantities |
| POST | `/orders/{id}/returns` | `returns.create`: partial/full return + optional refund payment record |
| GET | `/settings` | Tenant currency, tax mode, units, discount limits, guest mode (read-only) |
| GET | `/app/version` | Latest APK version for the update prompt (public) |

### Order request (client sends inputs only, never prices or totals)
```json
{
  "customer_id": 12,
  "items": [ { "product_id": 5, "quantity": 2, "discount_type": "percentage", "discount_value": 10 } ],
  "order_discount_type": "fixed",
  "order_discount_value": 50,
  "guest_name": null,
  "notes": "",
  "payments": [
    { "method": "cash", "amount": 500 },
    { "method": "online", "channel": "upi", "amount": 230.5, "reference": "UPI-412233998812" },
    { "method": "cheque", "amount": 1000, "reference": "004512", "cheque_bank": "HDFC", "cheque_date": "2026-12-05" }
  ]
}
```
Quantities may be decimal (e.g. `1.250` kg). The server rejects fractional quantities for whole-unit products.
