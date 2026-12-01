import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:oms_app/core/network/api_exception.dart';
import 'package:oms_app/features/auth/session.dart';
import 'package:oms_app/features/cart/cart_controller.dart';
import 'package:oms_app/features/cart/cart_state.dart';
import 'package:oms_app/features/customers/customer.dart';
import 'package:oms_app/features/orders/order_models.dart';
import 'package:oms_app/features/products/product.dart';

Product product(int id, {String unit = 'pcs', bool decimal = false}) => Product(
      id: id,
      name: 'P$id',
      sku: 'SKU$id',
      unit: unit,
      allowsDecimal: decimal,
      sellingPrice: '100.000',
      stock: '10.000',
      lowStock: false,
    );

void main() {
  group('Cart', () {
    late ProviderContainer container;
    CartController cart() => container.read(cartProvider.notifier);

    setUp(() => container = ProviderContainer());
    tearDown(() => container.dispose());

    test('adding the same product merges quantities (including decimals)', () {
      cart().add(product(1, unit: 'kg', decimal: true), '1.25');
      cart().add(product(1, unit: 'kg', decimal: true), '0.5');
      cart().add(product(2), '1');

      final state = container.read(cartProvider);
      expect(state.itemCount, 2);
      expect(state.lines.first.quantity, '1.75');
    });

    test('stepping to zero removes the line', () {
      cart().add(product(1), '1');
      cart().step(1, -1);
      expect(container.read(cartProvider).isEmpty, isTrue);
    });

    test('request body contains inputs only — never prices or tenant ids', () {
      cart().add(product(1), '2');
      cart().setLineDiscount(1, 'percentage', '10');
      cart().setOrderDiscount('fixed', '50');
      cart().setCustomer(const Customer(id: 7, name: 'Anil'));

      final body = container.read(cartProvider).toRequest();
      expect(body, {
        'customer_id': 7,
        'items': [
          {'product_id': 1, 'quantity': '2', 'discount_type': 'percentage', 'discount_value': '10'},
        ],
        'order_discount_type': 'fixed',
        'order_discount_value': '50',
      });
      expect(body.containsKey('tenant_id'), isFalse);
      expect(body.toString().contains('selling_price'), isFalse);
    });

    test('zero discounts are dropped and walk-in customer sends no id', () {
      cart().add(product(1), '1');
      cart().setLineDiscount(1, 'fixed', '0');
      cart().setCustomer(const Customer(id: 1, name: 'Walk-in Customer', isWalkIn: true));

      final body = container.read(cartProvider).toRequest();
      expect(body.containsKey('customer_id'), isFalse);
      expect((body['items'] as List).first, {'product_id': 1, 'quantity': '1'});
    });
  });

  group('Models', () {
    test('business formats money with its currency decimals', () {
      const inr = Business(name: 'S', code: 'S', currencyCode: 'INR', currencySymbol: '₹', currencyDecimals: 2, taxMode: 'gst_india');
      const kwd = Business(name: 'K', code: 'K', currencyCode: 'KWD', currencySymbol: 'KWD', currencyDecimals: 3, taxMode: 'none');
      const jpy = Business(name: 'J', code: 'J', currencyCode: 'JPY', currencySymbol: '¥', currencyDecimals: 0, taxMode: 'none');

      expect(inr.formatMoney('1234567.5'), '₹ 1,234,567.50');
      expect(kwd.formatMoney('0.375'), 'KWD 0.375');
      expect(jpy.formatMoney('200'), '¥ 200');
    });

    test('access info: grace is allowed, suspension is not', () {
      expect(AccessInfo.fromJson({'code': 'SUBSCRIPTION_GRACE', 'message': ''}).allowed, isTrue);
      expect(AccessInfo.fromJson({'code': 'TENANT_SUSPENDED', 'message': ''}).allowed, isFalse);
      expect(const ApiException(message: '', code: 'SUBSCRIPTION_EXPIRED').isAccessBlocked, isTrue);
    });

    test('invoice sharing needs both the permission and the plan feature', () {
      Session session(List<String> perms, Map<String, dynamic> features) => Session.fromJson({
            'user': {'id': 1, 'name': 'A', 'username': 'a', 'permissions': perms},
            'business': {'name': 'B', 'code': 'B', 'currency_code': 'INR'},
            'settings': <String, dynamic>{},
            'access': {'code': 'OK', 'message': ''},
            'features': features,
          });

      expect(session(['invoices.view'], {'invoice': true}).canShareInvoices, isTrue);
      expect(session(['invoices.view'], {'invoice': false}).canShareInvoices, isFalse);
      expect(session([], {'invoice': true}).canShareInvoices, isFalse);
      expect(session(['invoices.view'], {}).canShareInvoices, isFalse);
    });

    test('order exposes after-sale state; refund payload carries no amount', () {
      final order = Order.fromJson({
        'id': 9, 'order_number': 'ORD-1', 'order_status': 'partially_returned', 'payment_status': 'paid',
        'paid_total': '300.000', 'refunded_total': '100.000', 'balance_due': '0.000',
        'items': [
          {'id': 5, 'product_name': 'Widget', 'sku': 'W', 'unit': 'pcs', 'quantity': '3.000', 'returnable_quantity': '2', 'unit_price': '100', 'discount_amount': '0', 'tax_amount': '0', 'line_total': '300'},
        ],
        'payments': [
          {'id': 1, 'type': 'payment', 'method': 'cheque', 'amount': '50', 'status': 'pending'},
        ],
        'returns': [
          {'return_number': 'RET-1', 'refund_total': '100.000', 'created_at': '2026-12-01T10:00:00Z'},
        ],
      });

      expect(order.canBeReturned, isTrue);
      expect(order.canBeCancelled, isFalse);
      expect(order.netPaid, 200);
      expect(order.items.single.returnable, 2);
      expect(order.payments.single.isPendingCheque, isTrue);
      expect(order.returns.single.number, 'RET-1');

      const refund = PaymentEntry(method: 'online', amount: '0', channel: 'upi', reference: 'UPI-1');
      expect(refund.toRefundJson(), {'method': 'online', 'channel': 'upi', 'reference': 'UPI-1'});
    });

    test('order quote parses the server response', () {
      final quote = OrderQuote.fromJson({
        'lines': [
          {'product_id': 6, 'product_name': 'Earbuds', 'quantity': '2.000', 'unit': 'pcs', 'unit_price': '1999.00', 'discount_amount': '399.80', 'tax_name': 'GST 18%', 'tax_amount': '647.68', 'line_total': '4245.88'},
        ],
        'subtotal': '3598.20', 'discount_amount': '0.00', 'taxable_total': '3598.20', 'tax_amount': '647.68',
        'cgst_total': '323.84', 'sgst_total': '323.84', 'igst_total': '0.00', 'round_off': '0.12', 'total_amount': '4246.00', 'inter_state': false,
      });

      expect(quote.total, 4246.0);
      expect(quote.lines.single.taxName, 'GST 18%');
    });
  });
}
