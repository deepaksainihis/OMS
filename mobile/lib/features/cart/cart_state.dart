import '../customers/customer.dart';
import '../products/product.dart';

/// One product in the cart. Quantities and discounts are kept as the user
/// typed them (strings); the server validates and prices everything.
class CartLine {
  const CartLine({required this.product, required this.quantity, this.discountType, this.discountValue});

  final Product product;
  final String quantity;
  final String? discountType; // 'fixed' | 'percentage'
  final String? discountValue;

  double get quantityValue => double.tryParse(quantity) ?? 0;
  bool get hasDiscount => discountType != null && (double.tryParse(discountValue ?? '') ?? 0) > 0;

  CartLine copyWith({String? quantity, String? discountType, String? discountValue, bool clearDiscount = false}) => CartLine(
        product: product,
        quantity: quantity ?? this.quantity,
        discountType: clearDiscount ? null : (discountType ?? this.discountType),
        discountValue: clearDiscount ? null : (discountValue ?? this.discountValue),
      );

  Map<String, dynamic> toJson() => {
        'product_id': product.id,
        'quantity': quantity,
        if (hasDiscount) 'discount_type': discountType,
        if (hasDiscount) 'discount_value': discountValue,
      };
}

class CartState {
  const CartState({this.lines = const [], this.customer, this.orderDiscountType, this.orderDiscountValue, this.notes});

  final List<CartLine> lines;
  final Customer? customer; // null = walk-in
  final String? orderDiscountType;
  final String? orderDiscountValue;
  final String? notes;

  bool get isEmpty => lines.isEmpty;
  int get itemCount => lines.length;
  bool get hasOrderDiscount => orderDiscountType != null && (double.tryParse(orderDiscountValue ?? '') ?? 0) > 0;

  CartState copyWith({
    List<CartLine>? lines,
    Customer? customer,
    bool clearCustomer = false,
    String? orderDiscountType,
    String? orderDiscountValue,
    bool clearOrderDiscount = false,
    String? notes,
  }) =>
      CartState(
        lines: lines ?? this.lines,
        customer: clearCustomer ? null : (customer ?? this.customer),
        orderDiscountType: clearOrderDiscount ? null : (orderDiscountType ?? this.orderDiscountType),
        orderDiscountValue: clearOrderDiscount ? null : (orderDiscountValue ?? this.orderDiscountValue),
        notes: notes ?? this.notes,
      );

  /// Request body for /orders/quote and /orders — inputs only, never prices.
  Map<String, dynamic> toRequest() => {
        if (customer != null && !customer!.isWalkIn) 'customer_id': customer!.id,
        'items': lines.map((l) => l.toJson()).toList(),
        if (hasOrderDiscount) 'order_discount_type': orderDiscountType,
        if (hasOrderDiscount) 'order_discount_value': orderDiscountValue,
        if (notes != null && notes!.isNotEmpty) 'notes': notes,
      };
}

/// A payment entered at checkout (cash / cheque / online).
class PaymentEntry {
  const PaymentEntry({required this.method, required this.amount, this.channel, this.reference, this.chequeBank, this.chequeDate});

  final String method; // cash | cheque | online
  final String amount;
  final String? channel; // upi | card | bank_transfer | other
  final String? reference;
  final String? chequeBank;
  final String? chequeDate; // yyyy-MM-dd

  Map<String, dynamic> toJson() => {
        'method': method,
        'amount': amount,
        if (channel != null) 'channel': channel,
        if (reference != null && reference!.isNotEmpty) 'reference': reference,
        if (chequeBank != null) 'cheque_bank': chequeBank,
        if (chequeDate != null) 'cheque_date': chequeDate,
      };

  /// Refund method details; the server calculates the refund amount itself.
  Map<String, dynamic> toRefundJson() => toJson()..remove('amount');

  String get label => switch (method) {
        'cash' => 'Cash',
        'cheque' => 'Cheque ${reference ?? ''}',
        _ => '${(channel ?? 'online').replaceAll('_', ' ').toUpperCase()} ${reference ?? ''}',
      };
}
