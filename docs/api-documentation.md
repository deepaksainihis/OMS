# API Documentation — v1

Status: **implemented (Stage 1D, 2026-12-01)**. Consumer: the common Android app.
The Super Admin and Business portals are Filament (session auth) and do not use this API.

- Base URL: `https://oms.sdcreativetech.com/api/v1` (dev: `http://127.0.0.1:8088/api/v1`, emulator: `http://10.0.2.2:8088/api/v1`)
- Headers: `Accept: application/json`, `Authorization: Bearer <token>`
- The business (tenant) is **always** derived from the token's user. A `tenant_id` sent in the body, query or headers is ignored.

## Envelope
```json
{ "success": true,  "message": "OK", "data": { }, "meta": { "pagination": { "current_page": 1, "per_page": 30, "total": 120, "last_page": 4 } } }
{ "success": false, "message": "Insufficient stock for Wireless Earbuds Pro. Available: 2.000.", "error_code": "INSUFFICIENT_STOCK", "errors": { } }
```

### Error codes
| HTTP | error_code | Meaning |
|---|---|---|
| 401 | `INVALID_CREDENTIALS` | Wrong business code / login / password / PIN (deliberately generic) |
| 401 | `UNAUTHENTICATED` | Missing, expired (30 days; guests: end of day) or revoked token |
| 403 | `USER_INACTIVE` | Employee account deactivated |
| 403 | `TENANT_SUSPENDED` | Business manually suspended by the platform |
| 403 | `SUBSCRIPTION_PENDING_PAYMENT` / `SUBSCRIPTION_SUSPENDED` / `SUBSCRIPTION_EXPIRED` | Subscription not usable (after grace) |
| 403 | `ACTION_NOT_ALLOWED`, `DISCOUNT_NOT_ALLOWED`, `FORBIDDEN` | Missing permission |
| 404 | `NOT_FOUND`, `PRODUCT_NOT_FOUND` | Unknown record **or a record of another business** (indistinguishable) |
| 422 | `VALIDATION_FAILED` | Field errors in `errors` |
| 422 | `INSUFFICIENT_STOCK`, `INVALID_PRODUCT`, `INVALID_CUSTOMER`, `INVALID_QUANTITY`, `INVALID_DISCOUNT`, `INVALID_PAYMENT`, `EMPTY_ORDER`, `GUEST_NAME_REQUIRED` | Business rule violations |
| 429 | `TOO_MANY_ATTEMPTS` | Rate limit (login: 10/min per IP, 20/min per business code; API: 180/min per user) |

## Endpoints

### Auth
| Method | Path | Body / query | Notes |
|---|---|---|---|
| POST | `/auth/login` | `business_code, login, password, device_name` | `login` = username, mobile or email (unique per business). Returns `token`, `expires_at` and the session (below). Blocked businesses are refused with their access code |
| POST | `/auth/guest-login` | `business_code, pin, device_name` | Only when guest mode is on (setting + plan feature). Token expires at the end of the business's day |
| GET | `/auth/me` | — | Session; **works while the business is blocked** so the app can show why (`access.code`) |
| POST | `/auth/logout` | — | Revokes the current token |

Session payload: `user {id, name, username, mobile, email, is_owner, is_guest, role, permissions[]}`, `business {name, code, currency_code, currency_symbol, currency_decimals, tax_mode, state}`, `settings {prices_include_tax, round_off, max_line_discount_pct, max_order_discount_pct, units}`, `access {code, message, grace_days_left}`.

### Catalog, customers, dashboard (require an active business)
| Method | Path | Permission | Notes |
|---|---|---|---|
| GET | `/dashboard` | — | `today_orders`, `today_sales` (net of returns), `scope` (`all`/`own`), `recent_orders` |
| GET | `/categories` | products.view | Active categories |
| GET | `/products?search=&category_id=&sku=&page=&per_page=` | products.view | Active products; search matches name, SKU or exact barcode |
| GET | `/products/lookup?code=` | products.view | Exact barcode / QR / SKU (scanner) |
| GET | `/products/{id}` | products.view | |
| GET | `/customers?search=` | customers.view | Walk-in customer listed first |
| POST | `/customers` | customers.create | `name, mobile?, email?, address?, state?, tax_id?` |
| GET | `/app/version` | public | Latest APK version (update prompt) |

### Orders
| Method | Path | Permission | Notes |
|---|---|---|---|
| POST | `/orders/quote` | — | Server price calculation of a cart; nothing saved |
| POST | `/orders` | orders.create (+ orders.apply_discount for discounts, payments.create for payments) | Header `Idempotency-Key` (8–64 chars) makes retries safe |
| GET | `/orders?from=&to=&status=&search=&page=` | orders.view_all / orders.view_own | Own orders only without view_all |
| GET | `/orders/{id}` | same | Items, payments, balance due |
| GET | `/orders/{id}/invoice` | invoices.view + plan feature `invoice` | PDF (inline; `?download=1` for attachment). 404 for orders the user may not see |
| POST | `/orders/{id}/payments` | payments.create | `method, amount, channel?, reference?, cheque_bank?, cheque_date?, notes?` — amount ≤ balance due; cheques stay pending until settled |
| POST | `/orders/{id}/returns/preview` | returns.create | `items[{order_item_id, quantity}]` → `refund_total`, `refundable_now`, `fully_returned` (nothing saved; same rules as the real return) |
| POST | `/orders/{id}/returns` | returns.create | `items[{order_item_id, quantity, restock?}]`, `reason?`, `refund?{method, channel?, reference?, cheque_bank?, cheque_date?}` — refund amount is calculated by the server (capped at what was paid) |
| POST | `/orders/{id}/cancel` | orders.cancel | `reason`, `refund?{method …}` — only confirmed orders without returns; restocks everything and refunds what was paid |
| POST | `/payments/{id}/settle` | payments.create | `cleared: true\|false` — pending cheque → completed / bounced |

All after-sale endpoints return the updated order (with `items[].returnable_quantity`, `payments[].id`, `returns[]`). Orders the user may not see (other business, or another employee's order without `orders.view_all`) return 404.

Cart / order body — **inputs only**; any price or total sent is ignored:
```json
{
  "customer_id": 12,
  "items": [ { "product_id": 5, "quantity": "1.250", "discount_type": "percentage", "discount_value": 10 } ],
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
Quantities may be decimal (max 3 places) only for decimal units (kg, l, …). Cheques count as paid once cleared in the Business Portal.
