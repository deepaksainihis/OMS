import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:material_ui/material_ui.dart';

import '../../core/format.dart';
import '../../core/providers.dart';
import '../../core/widgets/state_views.dart';
import '../auth/session.dart';
import '../auth/session_provider.dart';
import '../dashboard/dashboard_screen.dart';
import '../payments/payment_sheet.dart';
import 'invoice_share_button.dart';
import 'order_models.dart';
import 'order_tile.dart';

final orderDetailProvider = FutureProvider.autoDispose.family((ref, int id) => ref.watch(orderRepositoryProvider).get(id));

/// Order details + after-sale actions (collect payment, return, cancel,
/// cheque cleared / bounced). Each action is shown only when the user has the
/// permission and the order's state allows it; the server checks both again.
class OrderDetailScreen extends ConsumerStatefulWidget {
  const OrderDetailScreen({super.key, required this.orderId});

  final int orderId;

  @override
  ConsumerState<OrderDetailScreen> createState() => _OrderDetailScreenState();
}

class _OrderDetailScreenState extends ConsumerState<OrderDetailScreen> {
  bool _busy = false;

  Future<void> _run(Future<Object?> Function() action, String success) async {
    setState(() => _busy = true);
    try {
      await action();
      ref.invalidate(orderDetailProvider(widget.orderId));
      ref.invalidate(dashboardProvider);
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(success), behavior: SnackBarBehavior.floating));
      }
    } catch (e) {
      if (mounted) showError(context, e);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _collectPayment(Order o, Session session) async {
    final entry = await showPaymentSheet(context,
        title: 'Collect payment', maxAmount: o.balance, decimals: session.business.currencyDecimals, symbol: session.business.currencySymbol, submitLabel: 'Record payment');
    if (entry != null) await _run(() => ref.read(orderRepositoryProvider).pay(o.id, entry), 'Payment recorded');
  }

  Future<void> _cancel(Order o, Session session) async {
    final reason = TextEditingController();
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (c) => AlertDialog(
        title: Text('Cancel ${o.orderNumber}?'),
        content: Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.start, children: [
          const Text('All items go back to stock.'),
          if (o.netPaid > 0) Text('${session.money('${o.netPaid}')} will be refunded — you will choose how next.'),
          const SizedBox(height: 12),
          TextField(controller: reason, autofocus: true, decoration: const InputDecoration(labelText: 'Reason *')),
        ]),
        actions: [
          TextButton(onPressed: () => Navigator.pop(c, false), child: const Text('Keep order')),
          FilledButton(
            style: FilledButton.styleFrom(backgroundColor: Theme.of(c).colorScheme.error),
            onPressed: () => reason.text.trim().isEmpty ? null : Navigator.pop(c, true),
            child: const Text('Cancel order'),
          ),
        ],
      ),
    );
    if (confirmed != true || !mounted) return;

    final refund = o.netPaid > 0
        ? await showPaymentSheet(context, title: 'Refund ${session.money('${o.netPaid}')} by', decimals: session.business.currencyDecimals, symbol: session.business.currencySymbol, submitLabel: 'Refund & cancel')
        : null;
    if (o.netPaid > 0 && refund == null) return;

    await _run(() => ref.read(orderRepositoryProvider).cancel(o.id, reason: reason.text.trim(), refund: refund), 'Order cancelled');
  }

  Future<void> _settle(OrderPayment p, bool cleared) => _run(
        () => ref.read(orderRepositoryProvider).settleCheque(p.id, cleared: cleared),
        cleared ? 'Cheque cleared' : 'Cheque marked as bounced',
      );

  @override
  Widget build(BuildContext context) {
    final session = ref.watch(sessionProvider);
    final order = ref.watch(orderDetailProvider(widget.orderId));
    final theme = Theme.of(context);

    return Scaffold(
      appBar: AppBar(
        title: Text(order.value?.orderNumber ?? 'Order'),
        actions: [if (order.value != null) InvoiceShareButton(order: order.value!)],
        bottom: _busy ? const PreferredSize(preferredSize: Size.fromHeight(3), child: LinearProgressIndicator()) : null,
      ),
      body: order.when(
        loading: () => const LoadingView(),
        error: (e, _) => ErrorView(error: e, onRetry: () => ref.invalidate(orderDetailProvider(widget.orderId))),
        data: (o) {
          Widget row(String label, String value, {bool bold = false}) => Padding(
                padding: const EdgeInsets.symmetric(vertical: 2),
                child: Row(children: [
                  Expanded(child: Text(label)),
                  Text(value, style: bold ? const TextStyle(fontWeight: FontWeight.bold, fontSize: 16) : null),
                ]),
              );
          bool has(String v) => (double.tryParse(v) ?? 0) != 0;

          final canPay = session.can('payments.create') && !o.isCancelled && o.balance > 0;
          final canReturn = session.can('returns.create') && o.canBeReturned && o.items.any((i) => i.returnable > 0);
          final canCancel = session.can('orders.cancel') && o.canBeCancelled;

          return RefreshIndicator(
            onRefresh: () => ref.refresh(orderDetailProvider(widget.orderId).future),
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
              if (canPay || canReturn || canCancel)
                Padding(
                  padding: const EdgeInsets.symmetric(vertical: 4),
                  child: Wrap(spacing: 8, runSpacing: 8, children: [
                    if (canPay)
                      FilledButton.icon(
                        onPressed: _busy ? null : () => _collectPayment(o, session),
                        icon: const Icon(Icons.payments_outlined),
                        label: Text('Collect ${session.money(o.balanceDue)}'),
                      ),
                    if (canReturn)
                      FilledButton.tonalIcon(
                        onPressed: _busy
                            ? null
                            : () async {
                                final changed = await context.push<bool>('/order/${o.id}/return', extra: o);
                                if (changed == true) {
                                  ref.invalidate(orderDetailProvider(widget.orderId));
                                  ref.invalidate(dashboardProvider);
                                }
                              },
                        icon: const Icon(Icons.assignment_return_outlined),
                        label: const Text('Return items'),
                      ),
                    if (canCancel)
                      OutlinedButton.icon(
                        onPressed: _busy ? null : () => _cancel(o, session),
                        icon: Icon(Icons.cancel_outlined, color: theme.colorScheme.error),
                        label: Text('Cancel order', style: TextStyle(color: theme.colorScheme.error)),
                      ),
                  ]),
                ),
              Card(
                child: Column(children: [
                  for (final item in o.items)
                    ListTile(
                      dense: true,
                      title: Text(item.productName),
                      subtitle: Text('${Fmt.qty(item.quantity)} ${item.unit} × ${session.money(item.unitPrice)}'
                          '${has(item.discountAmount) ? ' · −${session.money(item.discountAmount)}' : ''}'
                          '${item.taxName != null ? ' · ${item.taxName}' : ''}'
                          '${item.returnable < (double.tryParse(item.quantity) ?? 0) ? ' · returned ${Fmt.qty('${(double.tryParse(item.quantity) ?? 0) - item.returnable}')}' : ''}'),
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
                    row('Paid', session.money('${o.netPaid}')),
                    row('Balance due', session.money(o.balanceDue), bold: o.balance > 0),
                  ]),
                ),
              ),
              if (o.payments.isNotEmpty) ...[
                Padding(padding: const EdgeInsets.fromLTRB(4, 12, 4, 4), child: Text('Payments & refunds', style: theme.textTheme.titleMedium)),
                Card(
                  child: Column(children: [
                    for (final p in o.payments)
                      ListTile(
                        dense: true,
                        title: Text(p.label),
                        subtitle: Text([if (p.reference != null) p.reference!, if (p.status != 'completed') p.status].join(' · ')),
                        trailing: Row(mainAxisSize: MainAxisSize.min, children: [
                          Text(session.money(p.amount)),
                          if (p.isPendingCheque && session.can('payments.create'))
                            PopupMenuButton<bool>(
                              tooltip: 'Cheque status',
                              enabled: !_busy,
                              onSelected: (cleared) => _settle(p, cleared),
                              itemBuilder: (_) => const [
                                PopupMenuItem(value: true, child: Text('Cheque cleared')),
                                PopupMenuItem(value: false, child: Text('Cheque bounced')),
                              ],
                            ),
                        ]),
                      ),
                  ]),
                ),
              ],
              if (o.returns.isNotEmpty) ...[
                Padding(padding: const EdgeInsets.fromLTRB(4, 12, 4, 4), child: Text('Returns', style: theme.textTheme.titleMedium)),
                Card(
                  child: Column(children: [
                    for (final r in o.returns)
                      ListTile(
                        dense: true,
                        title: Text(r.number),
                        subtitle: Text([Fmt.dateTime(r.createdAt), if (r.reason != null) r.reason!].join(' · ')),
                        trailing: Text(session.money(r.refund)),
                      ),
                  ]),
                ),
              ],
              const SizedBox(height: 24),
            ]),
          );
        },
      ),
    );
  }
}
