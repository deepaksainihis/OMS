import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../customers/customer.dart';
import '../products/product.dart';
import 'cart_state.dart';

final cartProvider = NotifierProvider<CartController, CartState>(CartController.new);

/// In-memory cart for the current sale.
class CartController extends Notifier<CartState> {
  @override
  CartState build() => const CartState();

  /// Adds a product, merging with an existing line of the same product.
  void add(Product product, String quantity) {
    final index = state.lines.indexWhere((l) => l.product.id == product.id);
    if (index >= 0) {
      final line = state.lines[index];
      final merged = (line.quantityValue + (double.tryParse(quantity) ?? 0));
      _replace(index, line.copyWith(quantity: _qty(merged)));
    } else {
      state = state.copyWith(lines: [...state.lines, CartLine(product: product, quantity: quantity)]);
    }
  }

  void setQuantity(int productId, String quantity) {
    final index = state.lines.indexWhere((l) => l.product.id == productId);
    if (index < 0) return;
    if ((double.tryParse(quantity) ?? 0) <= 0) {
      remove(productId);
    } else {
      _replace(index, state.lines[index].copyWith(quantity: quantity));
    }
  }

  void step(int productId, int delta) {
    final line = state.lines.firstWhere((l) => l.product.id == productId);
    setQuantity(productId, _qty(line.quantityValue + delta));
  }

  void setLineDiscount(int productId, String? type, String? value) {
    final index = state.lines.indexWhere((l) => l.product.id == productId);
    if (index < 0) return;
    final clear = type == null || (double.tryParse(value ?? '') ?? 0) <= 0;
    _replace(index, state.lines[index].copyWith(discountType: type, discountValue: value, clearDiscount: clear));
  }

  void setOrderDiscount(String? type, String? value) {
    final clear = type == null || (double.tryParse(value ?? '') ?? 0) <= 0;
    state = state.copyWith(orderDiscountType: type, orderDiscountValue: value, clearOrderDiscount: clear);
  }

  void setCustomer(Customer? customer) =>
      state = customer == null ? state.copyWith(clearCustomer: true) : state.copyWith(customer: customer);

  void setNotes(String notes) => state = state.copyWith(notes: notes);

  void remove(int productId) => state = state.copyWith(lines: state.lines.where((l) => l.product.id != productId).toList());

  void clear() => state = const CartState();

  void _replace(int index, CartLine line) {
    final lines = [...state.lines];
    lines[index] = line;
    state = state.copyWith(lines: lines);
  }

  String _qty(double v) => v.toStringAsFixed(3).replaceFirst(RegExp(r'\.?0+$'), '');
}
