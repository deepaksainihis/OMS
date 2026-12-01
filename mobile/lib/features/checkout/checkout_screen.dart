import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:material_ui/material_ui.dart';
import 'package:uuid/uuid.dart';

import '../../core/format.dart';
import '../../core/network/api_exception.dart';
import '../../core/providers.dart';
import '../../core/widgets/state_views.dart';
import '../auth/session.dart';
import '../auth/session_provider.dart';
import '../cart/cart_controller.dart';
import '../cart/cart_screen.dart';
import '../cart/cart_state.dart';
import '../dashboard/dashboard_screen.dart';
import '../payments/payment_sheet.dart';

/// Order summary (server-priced) → payments → confirm.
///
/// One idempotency key is generated per checkout and reused for every retry,
/// so a timeout after the server saved the order can never create a duplicate.
class CheckoutScreen extends ConsumerStatefulWidget {
  const CheckoutScreen({super.key});

  @override
  ConsumerState<CheckoutScreen> createState() => _CheckoutScreenState();
}

class _CheckoutScreenState extends ConsumerState<CheckoutScreen> {
  final String _idempotencyKey = const Uuid().v4();
  final List<PaymentEntry> _payments = [];
  final _guestName = TextEditingController();
  final _notes = TextEditingController();
  bool _placing = false;

  @override
  void dispose() {
    _guestName.dispose();
    _notes.dispose();
    super.dispose();
  }

  double get _paid => _payments.fold(0, (sum, p) => sum + (double.tryParse(p.amount) ?? 0));

  Future<void> _addPayment(double remaining, Session session) async {
    final entry = await showPaymentSheet(
      context,
      title: 'Take payment',
      maxAmount: remaining,
      decimals: session.business.currencyDecimals,
      symbol: session.business.currencySymbol,
    );
    if (entry != null) setState(() => _payments.add(entry));
  }

  Future<void> _place() async {
    final session = ref.read(sessionProvider);
    if (session.user.isGuest && _guestName.text.trim().isEmpty) {
      showError(context, const ApiException(message: 'Please enter your name before placing the order.', code: 'GUEST_NAME_REQUIRED'));
      return;
    }

    setState(() => _placing = true);
    try {
      final cart = ref.read(cartProvider).copyWith(notes: _notes.text.trim());
      final order = await ref.read(orderRepositoryProvider).place(
            cart,
            payments: _payments,
            idempotencyKey: _idempotencyKey,
            guestName: session.user.isGuest ? _guestName.text.trim() : null,
          );
      ref.read(cartProvider.notifier).clear();
      ref.invalidate(dashboardProvider);
      if (mounted) context.go('/order-success/${order.id}');
    } on ApiException catch (e) {
      if (!mounted) return;
      showError(context, e.isNetwork
          ? const ApiException(message: 'Connection lost. Tap "Place order" again — the order will not be duplicated.', code: ApiException.network)
          : e);
      if (e.code == 'INSUFFICIENT_STOCK' || e.code == 'INVALID_PRODUCT') ref.invalidate(cartQuoteProvider);
    } finally {
      if (mounted) setState(() => _placing = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final session = ref.watch(sessionProvider);
    final cart = ref.watch(cartProvider);
    final quote = ref.watch(cartQuoteProvider);
    final theme = Theme.of(context);

    return Scaffold(
      appBar: AppBar(title: const Text('Order summary')),
      body: quote.when(
        loading: () => const LoadingView(message: 'Calculating…'),
        error: (e, _) => ErrorView(error: e, onRetry: () => ref.invalidate(cartQuoteProvider)),
        data: (q) {
          if (q == null) return const EmptyView(icon: Icons.remove_shopping_cart_outlined, title: 'Cart is empty');
          final remaining = (q.total - _paid).clamp(0, double.infinity).toDouble();

          return ListView(padding: const EdgeInsets.all(12), children: [
            Card(
              child: ListTile(
                leading: const Icon(Icons.person_outline),
                title: Text(cart.customer?.name ?? 'Walk-in Customer'),
                subtitle: Text(q.interState ? 'Inter-state sale (IGST)' : 'Customer'),
              ),
            ),
            Card(
              child: Column(children: [
                for (final line in q.lines)
                  ListTile(
                    dense: true,
                    title: Text(line.productName),
                    subtitle: Text('${Fmt.qty(line.quantity)} ${line.unit} × ${session.money(line.unitPrice)}'
                        '${(double.tryParse(line.discountAmount) ?? 0) > 0 ? ' · −${session.money(line.discountAmount)}' : ''}'
                        '${line.taxName != null ? ' · ${line.taxName}' : ''}'),
                    trailing: Text(session.money(line.lineTotal), style: const TextStyle(fontWeight: FontWeight.w600)),
                  ),
              ]),
            ),
            QuoteSummary(quote: q, session: session),
            const SizedBox(height: 8),
            Text('Payment', style: theme.textTheme.titleMedium),
            const SizedBox(height: 4),
            for (var i = 0; i < _payments.length; i++)
              Card(
                child: ListTile(
                  leading: Icon(switch (_payments[i].method) { 'cash' => Icons.payments_outlined, 'cheque' => Icons.description_outlined, _ => Icons.phone_android }),
                  title: Text(_payments[i].label),
                  subtitle: _payments[i].method == 'cheque' ? const Text('Counts as paid once the cheque clears') : null,
                  trailing: Row(mainAxisSize: MainAxisSize.min, children: [
                    Text(session.money(_payments[i].amount)),
                    IconButton(onPressed: () => setState(() => _payments.removeAt(i)), icon: const Icon(Icons.close)),
                  ]),
                ),
              ),
            if (session.can('payments.create') && remaining > 0)
              OutlinedButton.icon(
                onPressed: () => _addPayment(remaining, session),
                icon: const Icon(Icons.add_card),
                label: Text(_payments.isEmpty ? 'Take payment (${session.money('$remaining')})' : 'Add another payment (${session.money('$remaining')} left)'),
              ),
            if (_payments.isEmpty)
              Padding(
                padding: const EdgeInsets.only(top: 6),
                child: Text('No payment now — the order will be saved as unpaid.', style: theme.textTheme.bodySmall),
              ),
            const SizedBox(height: 16),
            if (session.user.isGuest) ...[
              TextField(controller: _guestName, decoration: const InputDecoration(labelText: 'Your name *', prefixIcon: Icon(Icons.badge_outlined)), textCapitalization: TextCapitalization.words),
              const SizedBox(height: 12),
            ],
            TextField(controller: _notes, decoration: const InputDecoration(labelText: 'Notes (optional)'), maxLines: 2),
            const SizedBox(height: 80),
          ]);
        },
      ),
      bottomNavigationBar: SafeArea(
        child: Padding(
          padding: const EdgeInsets.all(12),
          child: FilledButton.icon(
            onPressed: _placing || quote.value == null ? null : _place,
            icon: _placing ? const SizedBox.square(dimension: 20, child: CircularProgressIndicator(strokeWidth: 2)) : const Icon(Icons.check_circle_outline),
            label: Text(quote.value == null ? 'Place order' : 'Place order · ${session.money(quote.value!.totalAmount)}'),
            style: FilledButton.styleFrom(minimumSize: const Size.fromHeight(56)),
          ),
        ),
      ),
    );
  }
}
