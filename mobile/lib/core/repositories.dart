import '../features/auth/session.dart';
import '../features/cart/cart_state.dart';
import '../features/customers/customer.dart';
import '../features/orders/order_models.dart';
import '../features/products/product.dart';
import 'network/api_client.dart';

/// Data access for each feature. All business rules (pricing, stock,
/// permissions, tenant) are enforced by the server; repositories only map JSON.

class AuthRepository {
  AuthRepository(this._api);
  final ApiClient _api;

  Future<(String token, Session session)> login({required String businessCode, required String login, required String password, required String device}) async {
    final data = await _api.post('/auth/login', body: {'business_code': businessCode, 'login': login, 'password': password, 'device_name': device}) as Map<String, dynamic>;
    return (data['token'] as String, Session.fromJson(data));
  }

  Future<(String token, Session session)> guestLogin({required String businessCode, required String pin, required String device}) async {
    final data = await _api.post('/auth/guest-login', body: {'business_code': businessCode, 'pin': pin, 'device_name': device}) as Map<String, dynamic>;
    return (data['token'] as String, Session.fromJson(data));
  }

  Future<Session> me() async => Session.fromJson(await _api.get('/auth/me') as Map<String, dynamic>);

  Future<void> logout() => _api.post('/auth/logout');
}

class PagedResult<T> {
  const PagedResult(this.items, this.currentPage, this.lastPage);
  final List<T> items;
  final int currentPage;
  final int lastPage;
  bool get hasMore => currentPage < lastPage;
}

class CatalogRepository {
  CatalogRepository(this._api);
  final ApiClient _api;

  Future<PagedResult<Product>> search({String? query, int? categoryId, int page = 1}) async {
    final envelope = await _api.getEnvelope('/products', query: {'search': query, 'category_id': categoryId, 'page': page});
    final pagination = (envelope['meta'] as Map?)?['pagination'] as Map?;
    return PagedResult(
      (envelope['data'] as List).map((p) => Product.fromJson(p as Map<String, dynamic>)).toList(),
      pagination?['current_page'] as int? ?? 1,
      pagination?['last_page'] as int? ?? 1,
    );
  }

  /// Exact barcode / QR / SKU match (scanner).
  Future<Product> lookup(String code) async => Product.fromJson(await _api.get('/products/lookup', query: {'code': code}) as Map<String, dynamic>);

  Future<List<({int id, String name})>> categories() async =>
      (await _api.get('/categories') as List).map((c) => (id: c['id'] as int, name: c['name'] as String)).toList();
}

class CustomerRepository {
  CustomerRepository(this._api);
  final ApiClient _api;

  Future<List<Customer>> search(String? query) async {
    final data = await _api.get('/customers', query: {'search': query}) as List;
    return data.map((c) => Customer.fromJson(c as Map<String, dynamic>)).toList();
  }

  Future<Customer> create({required String name, String? mobile, String? email, String? state}) async =>
      Customer.fromJson(await _api.post('/customers', body: {'name': name, 'mobile': mobile, 'email': email, 'state': state}) as Map<String, dynamic>);
}

class OrderRepository {
  OrderRepository(this._api);
  final ApiClient _api;

  Future<OrderQuote> quote(CartState cart) async =>
      OrderQuote.fromJson(await _api.post('/orders/quote', body: cart.toRequest()) as Map<String, dynamic>);

  /// [idempotencyKey] stays the same for retries of the same checkout, so a
  /// lost response never creates a duplicate order.
  Future<Order> place(CartState cart, {required List<PaymentEntry> payments, required String idempotencyKey, String? guestName}) async {
    final body = {
      ...cart.toRequest(),
      'payments': payments.map((p) => p.toJson()).toList(),
      if (guestName != null) 'guest_name': guestName,
    };
    return Order.fromJson(await _api.post('/orders', body: body, headers: {'Idempotency-Key': idempotencyKey}) as Map<String, dynamic>);
  }

  Future<PagedResult<Order>> list({int page = 1, String? search}) async {
    final envelope = await _api.getEnvelope('/orders', query: {'page': page, 'search': search});
    final pagination = (envelope['meta'] as Map?)?['pagination'] as Map?;
    return PagedResult(
      (envelope['data'] as List).map((o) => Order.fromJson(o as Map<String, dynamic>)).toList(),
      pagination?['current_page'] as int? ?? 1,
      pagination?['last_page'] as int? ?? 1,
    );
  }

  Future<Order> get(int id) async => Order.fromJson(await _api.get('/orders/$id') as Map<String, dynamic>);

  // ---- After-sale actions (permissions enforced by the server) ----

  Future<Order> pay(int orderId, PaymentEntry payment) async =>
      Order.fromJson(await _api.post('/orders/$orderId/payments', body: payment.toJson()) as Map<String, dynamic>);

  /// Exact refund the server would give for these return lines (nothing saved).
  Future<({String refundTotal, String refundableNow, bool fullyReturned})> returnPreview(int orderId, List<Map<String, dynamic>> items) async {
    final data = await _api.post('/orders/$orderId/returns/preview', body: {'items': items}) as Map<String, dynamic>;
    return (refundTotal: '${data['refund_total']}', refundableNow: '${data['refundable_now']}', fullyReturned: data['fully_returned'] as bool? ?? false);
  }

  Future<Order> createReturn(int orderId, {required List<Map<String, dynamic>> items, String? reason, PaymentEntry? refund}) async =>
      Order.fromJson(await _api.post('/orders/$orderId/returns', body: {
        'items': items,
        if (reason != null && reason.isNotEmpty) 'reason': reason,
        if (refund != null) 'refund': refund.toRefundJson(),
      }) as Map<String, dynamic>);

  Future<Order> cancel(int orderId, {required String reason, PaymentEntry? refund}) async =>
      Order.fromJson(await _api.post('/orders/$orderId/cancel', body: {
        'reason': reason,
        if (refund != null) 'refund': refund.toRefundJson(),
      }) as Map<String, dynamic>);

  Future<Order> settleCheque(int paymentId, {required bool cleared}) async =>
      Order.fromJson(await _api.post('/payments/$paymentId/settle', body: {'cleared': cleared}) as Map<String, dynamic>);

  /// Invoice PDF bytes (server-rendered from the order's snapshots).
  Future<List<int>> invoicePdf(int orderId) => _api.getBytes('/orders/$orderId/invoice', query: {'download': 1});

  Future<({int todayOrders, String todaySales, String scope, List<Order> recent})> dashboard() async {
    final data = await _api.get('/dashboard') as Map<String, dynamic>;
    return (
      todayOrders: data['today_orders'] as int,
      todaySales: '${data['today_sales']}',
      scope: data['scope'] as String,
      recent: (data['recent_orders'] as List).map((o) => Order.fromJson(o as Map<String, dynamic>)).toList(),
    );
  }
}
