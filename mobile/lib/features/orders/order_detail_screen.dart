import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';

import '../../core/format.dart';
import '../../core/providers.dart';
import '../../core/widgets/state_views.dart';
import '../auth/session_provider.dart';
import 'invoice_share_button.dart';
import 'order_tile.dart';

final _orderDetailProvider = FutureProvider.autoDispose.family((ref, int id) => ref.watch(orderRepositoryProvider).get(id));

class OrderDetailScreen extends ConsumerWidget {
  const OrderDetailScreen({super.key, required this.orderId});

  final int orderId;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final session = ref.watch(sessionProvider);
    final order = ref.watch(_orderDetailProvider(orderId));
    final theme = Theme.of(context);

    return Scaffold(
      appBar: AppBar(
        title: Text(order.value?.orderNumber ?? 'Order'),
        actions: [if (order.value != null) InvoiceShareButton(order: order.value!)],
      ),
      body: order.when(
        loading: () => const LoadingView(),
        error: (e, _) => ErrorView(error: e, onRetry: () => ref.invalidate(_orderDetailProvider(orderId))),
        data: (o) {
          Widget row(String label, String value, {bool bold = false}) => Padding(
                padding: const EdgeInsets.symmetric(vertical: 2),
                child: Row(children: [
                  Expanded(child: Text(label)),
                  Text(value, style: bold ? const TextStyle(fontWeight: FontWeight.bold, fontSize: 16) : null),
                ]),
              );
          final has = (String v) => (double.tryParse(v) ?? 0) != 0;

          return RefreshIndicator(
            onRefresh: () => ref.refresh(_orderDetailProvider(orderId).future),
            child: ListView(padding: const EdgeInsets.all(12), children: [
              Card(
                child: ListTile(
                  title: Text(o.customerName),
                  subtitle: Text('${Fmt.dateTime(o.createdAt)}${o.createdBy != null ? '\nBy ${o.createdBy}' : ''}'),
                  isThreeLine: o.createdBy != null,
                  trailing: Column(mainAxisAlignment: MainAxisAlignment.center, crossAxisAlignment: CrossAxisAlignment.end, children: [
                    StatusChip(status: o.orderStatus, label: o.orderStatusLabel),
                    const SizedBox(height: 4),
                    StatusChip(status: o.paymentStatus, label: o.paymentStatusLabel),
                  ]),
                ),
              ),
              Card(
                child: Column(children: [
                  for (final item in o.items)
                    ListTile(
                      dense: true,
                      title: Text(item.productName),
                      subtitle: Text('${Fmt.qty(item.quantity)} ${item.unit} × ${session.money(item.unitPrice)}'
                          '${has(item.discountAmount) ? ' · −${session.money(item.discountAmount)}' : ''}'
                          '${item.taxName != null ? ' · ${item.taxName}' : ''}'),
                      trailing: Text(session.money(item.lineTotal)),
                    ),
                ]),
              ),
              Card(
                child: Padding(
                  padding: const EdgeInsets.all(16),
                  child: Column(children: [
                    row('Subtotal', session.money(o.subtotal)),
                    if (has(o.discountAmount)) row('Order discount', '− ${session.money(o.discountAmount)}'),
                    if (has(o.igstTotal)) row('IGST', session.money(o.igstTotal)),
                    if (has(o.cgstTotal)) ...[row('CGST', session.money(o.cgstTotal)), row('SGST', session.money(o.sgstTotal))],
                    if (!session.business.isGst && has(o.taxAmount)) row('Tax', session.money(o.taxAmount)),
                    if (has(o.roundOff)) row('Round-off', session.money(o.roundOff)),
                    const Divider(),
                    row('Total', session.money(o.totalAmount), bold: true),
                    row('Paid', session.money(o.paidTotal)),
                    row('Balance due', session.money(o.balanceDue), bold: has(o.balanceDue)),
                  ]),
                ),
              ),
              if (o.payments.isNotEmpty) ...[
                Padding(padding: const EdgeInsets.fromLTRB(4, 12, 4, 4), child: Text('Payments', style: theme.textTheme.titleMedium)),
                Card(
                  child: Column(children: [
                    for (final p in o.payments)
                      ListTile(
                        dense: true,
                        title: Text(p.label),
                        subtitle: Text([if (p.reference != null) p.reference!, if (p.status != 'completed') p.status].join(' · ')),
                        trailing: Text(session.money(p.amount)),
                      ),
                  ]),
                ),
              ],
            ]),
          );
        },
      ),
    );
  }
}
