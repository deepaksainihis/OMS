import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';

import '../../core/providers.dart';
import '../../core/widgets/state_views.dart';
import 'order_models.dart';
import 'order_tile.dart';

/// Order history (own orders or all, depending on the user's permission),
/// with "load more" paging.
class OrdersScreen extends ConsumerStatefulWidget {
  const OrdersScreen({super.key});

  @override
  ConsumerState<OrdersScreen> createState() => _OrdersScreenState();
}

class _OrdersScreenState extends ConsumerState<OrdersScreen> {
  final List<Order> _orders = [];
  int _page = 0;
  bool _hasMore = true;
  bool _loading = false;
  Object? _error;

  @override
  void initState() {
    super.initState();
    _load(reset: true);
  }

  Future<void> _load({bool reset = false}) async {
    if (_loading) return;
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final page = await ref.read(orderRepositoryProvider).list(page: reset ? 1 : _page + 1);
      setState(() {
        if (reset) _orders.clear();
        _orders.addAll(page.items);
        _page = page.currentPage;
        _hasMore = page.hasMore;
      });
    } catch (e) {
      setState(() => _error = e);
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    if (_orders.isEmpty && _loading) return const LoadingView();
    if (_orders.isEmpty && _error != null) return ErrorView(error: _error!, onRetry: () => _load(reset: true));
    if (_orders.isEmpty) {
      return RefreshIndicator(
        onRefresh: () => _load(reset: true),
        child: ListView(children: const [SizedBox(height: 120), EmptyView(icon: Icons.receipt_long_outlined, title: 'No orders yet')]),
      );
    }

    return RefreshIndicator(
      onRefresh: () => _load(reset: true),
      child: ListView.builder(
        padding: const EdgeInsets.all(12),
        itemCount: _orders.length + 1,
        itemBuilder: (_, i) {
          if (i < _orders.length) return OrderTile(order: _orders[i]);
          if (!_hasMore) return const SizedBox(height: 24);
          return Padding(
            padding: const EdgeInsets.all(8),
            child: _loading ? const Center(child: CircularProgressIndicator()) : OutlinedButton(onPressed: _load, child: const Text('Load more')),
          );
        },
      ),
    );
  }
}
