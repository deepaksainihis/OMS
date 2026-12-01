import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:material_ui/material_ui.dart';

import '../../core/providers.dart';
import '../../core/widgets/state_views.dart';
import '../auth/session_provider.dart';
import '../orders/invoice_share_button.dart';

final _orderProvider = FutureProvider.autoDispose.family((ref, int id) => ref.watch(orderRepositoryProvider).get(id));

/// Confirmation with the server-generated order number.
class OrderSuccessScreen extends ConsumerWidget {
  const OrderSuccessScreen({super.key, required this.orderId});

  final int orderId;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final session = ref.watch(sessionProvider);
    final order = ref.watch(_orderProvider(orderId));
    final theme = Theme.of(context);

    return Scaffold(
      body: SafeArea(
        child: order.when(
          loading: () => const LoadingView(),
          error: (e, _) => ErrorView(error: e, onRetry: () => ref.invalidate(_orderProvider(orderId))),
          data: (o) => Padding(
            padding: const EdgeInsets.all(24),
            child: Column(mainAxisAlignment: MainAxisAlignment.center, crossAxisAlignment: CrossAxisAlignment.stretch, children: [
              Icon(Icons.check_circle, size: 88, color: Colors.green.shade600),
              const SizedBox(height: 16),
              Text('Order placed', textAlign: TextAlign.center, style: theme.textTheme.headlineSmall),
              const SizedBox(height: 8),
              SelectableText(o.orderNumber, textAlign: TextAlign.center, style: theme.textTheme.headlineMedium?.copyWith(fontWeight: FontWeight.bold)),
              const SizedBox(height: 8),
              Text('${o.customerName} · ${session.money(o.totalAmount)}', textAlign: TextAlign.center),
              Text('Payment: ${o.paymentStatusLabel}', textAlign: TextAlign.center, style: theme.textTheme.bodySmall),
              const SizedBox(height: 32),
              FilledButton.icon(
                onPressed: () => context.go('/sell'),
                icon: const Icon(Icons.add_shopping_cart),
                label: const Text('New order'),
                style: FilledButton.styleFrom(minimumSize: const Size.fromHeight(54)),
              ),
              const SizedBox(height: 12),
              InvoiceShareButton(order: o, filled: true),
              const SizedBox(height: 8),
              OutlinedButton(onPressed: () => context.push('/order/${o.id}'), child: const Text('View order')),
              TextButton(onPressed: () => context.go('/home'), child: const Text('Back to home')),
            ]),
          ),
        ),
      ),
    );
  }
}
