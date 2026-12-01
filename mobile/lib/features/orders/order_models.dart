/// Server price calculation for a cart (POST /orders/quote).
class OrderQuote {
  const OrderQuote({
    required this.lines,
    required this.subtotal,
    required this.discountAmount,
    required this.taxableTotal,
    required this.taxAmount,
    required this.cgstTotal,
    required this.sgstTotal,
    required this.igstTotal,
    required this.roundOff,
    required this.totalAmount,
    required this.interState,
  });

  final List<QuoteLine> lines;
  final String subtotal;
  final String discountAmount;
  final String taxableTotal;
  final String taxAmount;
  final String cgstTotal;
  final String sgstTotal;
  final String igstTotal;
  final String roundOff;
  final String totalAmount;
  final bool interState;

  double get total => double.tryParse(totalAmount) ?? 0;

  factory OrderQuote.fromJson(Map<String, dynamic> json) => OrderQuote(
        lines: (json['lines'] as List).map((l) => QuoteLine.fromJson(l as Map<String, dynamic>)).toList(),
        subtotal: '${json['subtotal']}',
        discountAmount: '${json['discount_amount']}',
        taxableTotal: '${json['taxable_total']}',
        taxAmount: '${json['tax_amount']}',
        cgstTotal: '${json['cgst_total']}',
        sgstTotal: '${json['sgst_total']}',
        igstTotal: '${json['igst_total']}',
        roundOff: '${json['round_off']}',
        totalAmount: '${json['total_amount']}',
        interState: json['inter_state'] as bool? ?? false,
      );
}

class QuoteLine {
  const QuoteLine({
    required this.productId,
    required this.productName,
    required this.quantity,
    required this.unit,
    required this.unitPrice,
    required this.discountAmount,
    required this.taxName,
    required this.taxAmount,
    required this.lineTotal,
  });

  final int productId;
  final String productName;
  final String quantity;
  final String unit;
  final String unitPrice;
  final String discountAmount;
  final String? taxName;
  final String taxAmount;
  final String lineTotal;

  factory QuoteLine.fromJson(Map<String, dynamic> json) => QuoteLine(
        productId: json['product_id'] as int,
        productName: json['product_name'] as String,
        quantity: '${json['quantity']}',
        unit: json['unit'] as String? ?? 'pcs',
        unitPrice: '${json['unit_price']}',
        discountAmount: '${json['discount_amount']}',
        taxName: json['tax_name'] as String?,
        taxAmount: '${json['tax_amount']}',
        lineTotal: '${json['line_total']}',
      );
}

class Order {
  const Order({
    required this.id,
    required this.orderNumber,
    required this.createdAt,
    required this.customerName,
    required this.createdBy,
    required this.orderStatus,
    required this.orderStatusLabel,
    required this.paymentStatus,
    required this.paymentStatusLabel,
    required this.isInterState,
    required this.subtotal,
    required this.discountAmount,
    required this.taxAmount,
    required this.cgstTotal,
    required this.sgstTotal,
    required this.igstTotal,
    required this.roundOff,
    required this.totalAmount,
    required this.paidTotal,
    required this.balanceDue,
    required this.items,
    required this.payments,
    this.refundedTotal = '0',
    this.returns = const [],
  });

  final String refundedTotal;
  final List<({String number, String refund, String? reason, String createdAt})> returns;

  double get balance => double.tryParse(balanceDue) ?? 0;
  double get netPaid => (double.tryParse(paidTotal) ?? 0) - (double.tryParse(refundedTotal) ?? 0);
  bool get canBeReturned => orderStatus == 'confirmed' || orderStatus == 'partially_returned';
  bool get canBeCancelled => orderStatus == 'confirmed';
  bool get isCancelled => orderStatus == 'cancelled';

  final int id;
  final String orderNumber;
  final String createdAt;
  final String customerName;
  final String? createdBy;
  final String orderStatus;
  final String orderStatusLabel;
  final String paymentStatus;
  final String paymentStatusLabel;
  final bool isInterState;
  final String subtotal;
  final String discountAmount;
  final String taxAmount;
  final String cgstTotal;
  final String sgstTotal;
  final String igstTotal;
  final String roundOff;
  final String totalAmount;
  final String paidTotal;
  final String balanceDue;
  final List<OrderLine> items;
  final List<OrderPayment> payments;

  factory Order.fromJson(Map<String, dynamic> json) => Order(
        id: json['id'] as int,
        orderNumber: json['order_number'] as String,
        createdAt: json['created_at'] as String? ?? '',
        customerName: ((json['customer'] as Map?)?['name'] as String?) ?? 'Walk-in Customer',
        createdBy: json['created_by'] as String?,
        orderStatus: json['order_status'] as String,
        orderStatusLabel: json['order_status_label'] as String? ?? json['order_status'] as String,
        paymentStatus: json['payment_status'] as String,
        paymentStatusLabel: json['payment_status_label'] as String? ?? json['payment_status'] as String,
        isInterState: json['is_inter_state'] as bool? ?? false,
        subtotal: '${json['subtotal']}',
        discountAmount: '${json['discount_amount']}',
        taxAmount: '${json['tax_amount']}',
        cgstTotal: '${json['cgst_total']}',
        sgstTotal: '${json['sgst_total']}',
        igstTotal: '${json['igst_total']}',
        roundOff: '${json['round_off']}',
        totalAmount: '${json['total_amount']}',
        paidTotal: '${json['paid_total']}',
        balanceDue: '${json['balance_due']}',
        items: ((json['items'] as List?) ?? const []).map((i) => OrderLine.fromJson(i as Map<String, dynamic>)).toList(),
        payments: ((json['payments'] as List?) ?? const []).map((p) => OrderPayment.fromJson(p as Map<String, dynamic>)).toList(),
        refundedTotal: '${json['refunded_total'] ?? '0'}',
        returns: ((json['returns'] as List?) ?? const [])
            .map((r) => (
                  number: r['return_number'] as String,
                  refund: '${r['refund_total']}',
                  reason: r['reason'] as String?,
                  createdAt: r['created_at'] as String? ?? '',
                ))
            .toList(),
      );
}

class OrderLine {
  const OrderLine({
    this.id = 0,
    this.returnableQuantity = '0',
    required this.productName,
    required this.sku,
    required this.unit,
    required this.quantity,
    required this.unitPrice,
    required this.discountAmount,
    required this.taxName,
    required this.taxAmount,
    required this.lineTotal,
  });

  final String productName;
  final String sku;
  final String unit;
  final String quantity;
  final String unitPrice;
  final String discountAmount;
  final String? taxName;
  final String taxAmount;
  final String lineTotal;
  final int id;
  final String returnableQuantity;

  double get returnable => double.tryParse(returnableQuantity) ?? 0;

  factory OrderLine.fromJson(Map<String, dynamic> json) => OrderLine(
        id: json['id'] as int? ?? 0,
        returnableQuantity: '${json['returnable_quantity'] ?? '0'}',
        productName: json['product_name'] as String,
        sku: json['sku'] as String,
        unit: json['unit'] as String? ?? 'pcs',
        quantity: '${json['quantity']}',
        unitPrice: '${json['unit_price']}',
        discountAmount: '${json['discount_amount']}',
        taxName: json['tax_name'] as String?,
        taxAmount: '${json['tax_amount']}',
        lineTotal: '${json['line_total']}',
      );
}

class OrderPayment {
  const OrderPayment({this.id = 0, required this.type, required this.method, this.channel, this.reference, required this.amount, required this.status});

  final int id;
  final String type;

  bool get isPendingCheque => method == 'cheque' && status == 'pending' && type == 'payment';
  final String method;
  final String? channel;
  final String? reference;
  final String amount;
  final String status;

  factory OrderPayment.fromJson(Map<String, dynamic> json) => OrderPayment(
        id: json['id'] as int? ?? 0,
        type: json['type'] as String,
        method: json['method'] as String,
        channel: json['channel'] as String?,
        reference: json['reference'] as String?,
        amount: '${json['amount']}',
        status: json['status'] as String,
      );

  String get label {
    final m = switch (method) { 'cash' => 'Cash', 'cheque' => 'Cheque', _ => 'Online' };
    final c = channel == null ? '' : ' · ${channel!.replaceAll('_', ' ').toUpperCase()}';
    return '${type == 'refund' ? 'Refund · ' : ''}$m$c';
  }
}
