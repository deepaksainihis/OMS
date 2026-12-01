# OMS — Android app (Flutter)

One common APK for every business. Employees sign in with the **business code** plus their username / mobile / email and password (or the guest PIN). The app talks only to the REST API (`/api/v1`) — never to the database — and all prices, discounts, tax and stock are calculated and validated on the server.

## Structure (feature-first)
```
lib/
  main.dart, app/router.dart          app shell, routes & auth guards (go_router)
  core/                               config, API client (dio), secure storage, repositories, formatting, shared widgets
  features/
    auth/        login (employee / guest), splash, blocked screen, session
    dashboard/   today's orders & sales, recent orders
    products/    search, categories, barcode/QR scanner, add-to-cart sheet
    cart/        cart state (Riverpod Notifier), cart screen with live server quote
    customers/   choose / search / add customer
    checkout/    summary, payments (cash / cheque / online + references), place order
    orders/      history, order detail
```
State management: **Riverpod 3**. HTTP: **dio**. Token storage: **flutter_secure_storage** (Android Keystore). Scanning: **mobile_scanner**. Material: `package:material_ui` (Flutter 3.50+).

## Run
```bash
# Android emulator → Laravel dev server on the PC (default)
flutter run

# Physical phone on the same Wi-Fi → start Laravel with: php artisan serve --host=0.0.0.0 --port=8000
flutter run --dart-define=API_BASE_URL=http://<PC-IP>:8000/api/v1

# Release APK (point at the production HTTPS API)
flutter build apk --release --dart-define=API_BASE_URL=https://<domain>/api/v1
```
Plain HTTP is allowed in **debug builds only** (`android/app/src/debug/AndroidManifest.xml`).

## Tests
```bash
flutter analyze
flutter test
```

## Notes
- Retrying "Place order" after a network failure is safe: each checkout sends the same `Idempotency-Key`.
- A 401 returns to the login screen; a suspended / expired business shows the blocked screen.
- Release signing (keystore) is configured in Stage 3; never commit keystores.
