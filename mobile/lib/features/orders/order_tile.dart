import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:material_ui/material_ui.dart';

import '../../core/format.dart';
import '../auth/session_provider.dart';
import 'order_models.dart';

class OrderTile extends ConsumerWidget {
  const OrderTile({super.key, required this.order});

  final Order order;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final session = ref.watch(sessionProvider);

    return Card(
      margin: const EdgeInsets.only(bottom: 8),
      child: ListTile(
        onTap: () => context.push('/order/${order.id}'),
        title: Text(order.orderNumber, style: const TextStyle(fontWeight: FontWeight.w600)),
        subtitle: Text('${order.customerName} · ${Fmt.dateTime(order.createdAt)}'),
        trailing: Column(mainAxisAlignment: MainAxisAlignment.center, crossAxisAlignment: CrossAxisAlignment.end, children: [
          Text(session.money(order.totalAmount), style: const TextStyle(fontWeight: FontWeight.w600)),
          const SizedBox(height: 4),
          StatusChip(status: order.orderStatus == 'confirmed' ? order.paymentStatus : order.orderStatus,
              label: order.orderStatus == 'confirmed' ? order.paymentStatusLabel : order.orderStatusLabel),
        ]),
      ),
    );
  }
}

class StatusChip extends StatelessWidget {
  const StatusChip({super.key, required this.status, required this.label});

  final String status;
  final String label;

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;
    final color = switch (status) {
      'paid' || 'confirmed' => Colors.green.shade700,
      'partially_paid' || 'partially_returned' => Colors.orange.shade800,
      'unpaid' || 'cancelled' => scheme.error,
      _ => scheme.outline,
    };
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 2),
      decoration: BoxDecoration(color: color.withValues(alpha: 0.12), borderRadius: BorderRadius.circular(12)),
      child: Text(label, style: TextStyle(color: color, fontSize: 12, fontWeight: FontWeight.w600)),
    );
  }
}
