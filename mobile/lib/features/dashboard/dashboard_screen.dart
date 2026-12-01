import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:material_ui/material_ui.dart';

import '../../core/providers.dart';
import '../../core/widgets/state_views.dart';
import '../auth/session_provider.dart';
import '../orders/order_tile.dart';

final dashboardProvider = FutureProvider.autoDispose((ref) => ref.watch(orderRepositoryProvider).dashboard());

/// Today's orders and sales, quick actions and recent orders.
class DashboardScreen extends ConsumerWidget {
  const DashboardScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final session = ref.watch(sessionProvider);
    final data = ref.watch(dashboardProvider);
    final theme = Theme.of(context);

    return RefreshIndicator(
      onRefresh: () => ref.refresh(dashboardProvider.future),
      child: ListView(padding: const EdgeInsets.all(16), children: [
        data.when(
          loading: () => const SizedBox(height: 96, child: LoadingView()),
          error: (e, _) => ErrorView(error: e, onRetry: () => ref.invalidate(dashboardProvider)),
          data: (d) => Row(children: [
            Expanded(child: _StatCard(label: d.scope == 'all' ? "Today's orders" : 'My orders today', value: '${d.todayOrders}', icon: Icons.receipt_long)),
            const SizedBox(width: 12),
            Expanded(child: _StatCard(label: d.scope == 'all' ? "Today's sales" : 'My sales today', value: session.money(d.todaySales), icon: Icons.payments_outlined)),
          ]),
        ),
        const SizedBox(height: 16),
        Row(children: [
          Expanded(
            child: FilledButton.icon(
              onPressed: () => context.go('/sell'),
              icon: const Icon(Icons.add_shopping_cart),
              label: const Text('New order'),
              style: FilledButton.styleFrom(minimumSize: const Size.fromHeight(56)),
            ),
          ),
          const SizedBox(width: 12),
          Expanded(
            child: FilledButton.tonalIcon(
              onPressed: () => context.push('/scan'),
              icon: const Icon(Icons.qr_code_scanner),
              label: const Text('Scan'),
              style: FilledButton.styleFrom(minimumSize: const Size.fromHeight(56)),
            ),
          ),
        ]),
        const SizedBox(height: 24),
        Text('Recent orders', style: theme.textTheme.titleMedium),
        const SizedBox(height: 8),
        ...data.maybeWhen(
          data: (d) => d.recent.isEmpty
              ? [const EmptyView(icon: Icons.receipt_long_outlined, title: 'No orders yet', message: 'Orders you create will appear here.')]
              : d.recent.map((o) => OrderTile(order: o)).toList(),
          orElse: () => const <Widget>[],
        ),
      ]),
    );
  }
}

class _StatCard extends StatelessWidget {
  const _StatCard({required this.label, required this.value, required this.icon});

  final String label;
  final String value;
  final IconData icon;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    return Card(
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Icon(icon, color: theme.colorScheme.primary),
          const SizedBox(height: 8),
          FittedBox(child: Text(value, style: theme.textTheme.headlineSmall?.copyWith(fontWeight: FontWeight.bold))),
          Text(label, style: theme.textTheme.bodySmall),
        ]),
      ),
    );
  }
}
