import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:material_ui/material_ui.dart';

import '../../core/format.dart';
import '../../core/providers.dart';
import '../../core/widgets/state_views.dart';
import '../auth/session.dart';
import '../auth/session_provider.dart';
import '../orders/order_models.dart';
import 'cart_controller.dart';
import 'cart_state.dart';

/// Live server quote for the current cart (re-fetched whenever the cart changes).
final cartQuoteProvider = FutureProvider.autoDispose<OrderQuote?>((ref) async {
  final cart = ref.watch(cartProvider);
  if (cart.isEmpty) return null;
  return ref.watch(orderRepositoryProvider).quote(cart);
});

class CartScreen extends ConsumerWidget {
  const CartScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final session = ref.watch(sessionProvider);
    final cart = ref.watch(cartProvider);
    final quote = ref.watch(cartQuoteProvider);
    final canDiscount = session.can('orders.apply_discount');

    return Scaffold(
      appBar: AppBar(
        title: const Text('Cart'),
        actions: [
          if (!cart.isEmpty)
            IconButton(
              tooltip: 'Clear cart',
              icon: const Icon(Icons.delete_sweep_outlined),
              onPressed: () async {
                final ok = await showDialog<bool>(
                  context: context,
                  builder: (c) => AlertDialog(
                    title: const Text('Clear the cart?'),
                    actions: [
                      TextButton(onPressed: () => Navigator.pop(c, false), child: const Text('Cancel')),
                      FilledButton(onPressed: () => Navigator.pop(c, true), child: const Text('Clear')),
                    ],
                  ),
                );
                if (ok == true) ref.read(cartProvider.notifier).clear();
              },
            ),
        ],
      ),
      body: cart.isEmpty
          ? EmptyView(
              icon: Icons.remove_shopping_cart_outlined,
              title: 'Your cart is empty',
              message: 'Search or scan products to add them.',
              action: FilledButton.tonal(onPressed: () => context.go('/sell'), child: const Text('Add products')),
            )
          : ListView(padding: const EdgeInsets.fromLTRB(12, 8, 12, 24), children: [
              _CustomerCard(cart: cart),
              const SizedBox(height: 8),
              for (final line in cart.lines) _CartLineCard(line: line, session: session, canDiscount: canDiscount, quote: quote.value),
              if (canDiscount)
                Card(
                  child: ListTile(
                    leading: const Icon(Icons.local_offer_outlined),
                    title: const Text('Order discount'),
                    subtitle: Text(cart.hasOrderDiscount
                        ? (cart.orderDiscountType == 'percentage' ? '${cart.orderDiscountValue}%' : session.money(cart.orderDiscountValue))
                        : 'None (max ${Fmt.qty('${session.settings.maxOrderDiscountPct}')}%)'),
                    trailing: const Icon(Icons.edit_outlined),
                    onTap: () => _editDiscount(context, ref, title: 'Order discount', maxPct: session.settings.maxOrderDiscountPct,
                        type: cart.orderDiscountType, value: cart.orderDiscountValue,
                        onSave: (t, v) => ref.read(cartProvider.notifier).setOrderDiscount(t, v)),
                  ),
                ),
              const SizedBox(height: 8),
              quote.when(
                loading: () => const Padding(padding: EdgeInsets.all(24), child: LoadingView(message: 'Calculating totals…')),
                error: (e, _) => ErrorView(error: e, onRetry: () => ref.invalidate(cartQuoteProvider)),
                data: (q) => q == null ? const SizedBox.shrink() : QuoteSummary(quote: q, session: session),
              ),
            ]),
      bottomNavigationBar: cart.isEmpty
          ? null
          : SafeArea(
              child: Padding(
                padding: const EdgeInsets.all(12),
                child: FilledButton.icon(
                  onPressed: quote.hasValue && !quote.isLoading && quote.value != null ? () => context.push('/checkout') : null,
                  icon: const Icon(Icons.arrow_forward),
                  label: Text(quote.value == null ? 'Checkout' : 'Checkout · ${session.money(quote.value!.totalAmount)}'),
                  style: FilledButton.styleFrom(minimumSize: const Size.fromHeight(54)),
                ),
              ),
            ),
    );
  }
}

class _CustomerCard extends ConsumerWidget {
  const _CustomerCard({required this.cart});

  final CartState cart;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final c = cart.customer;
    return Card(
      child: ListTile(
        leading: const CircleAvatar(child: Icon(Icons.person_outline)),
        title: Text(c?.name ?? 'Walk-in Customer'),
        subtitle: Text(c == null || c.isWalkIn ? 'Tap to choose a customer' : c.subtitle),
        trailing: const Icon(Icons.chevron_right),
        onTap: () => context.push('/customers/pick'),
      ),
    );
  }
}

class _CartLineCard extends ConsumerWidget {
  const _CartLineCard({required this.line, required this.session, required this.canDiscount, required this.quote});

  final CartLine line;
  final Session session;
  final bool canDiscount;
  final OrderQuote? quote;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final p = line.product;
    final cart = ref.read(cartProvider.notifier);
    final priced = quote?.lines.where((l) => l.productId == p.id).firstOrNull;
    final theme = Theme.of(context);
    final overStock = line.quantityValue > p.stockValue;

    return Card(
      child: Padding(
        padding: const EdgeInsets.fromLTRB(12, 8, 4, 8),
        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Row(children: [
            Expanded(child: Text(p.name, style: theme.textTheme.titleSmall)),
            IconButton(tooltip: 'Remove', onPressed: () => cart.remove(p.id), icon: const Icon(Icons.close, size: 20)),
          ]),
          Text('${session.money(p.sellingPrice)} / ${p.unit} · ${p.sku}', style: theme.textTheme.bodySmall),
          if (overStock) Text('Only ${Fmt.qty(p.stock)} ${p.unit} in stock', style: TextStyle(color: theme.colorScheme.error, fontSize: 12)),
          const SizedBox(height: 4),
          Row(children: [
            IconButton.outlined(onPressed: () => cart.step(p.id, -1), icon: const Icon(Icons.remove, size: 18), visualDensity: VisualDensity.compact),
            InkWell(
              onTap: () => _editQuantity(context, ref),
              child: Padding(
                padding: const EdgeInsets.symmetric(horizontal: 12),
                child: Text('${Fmt.qty(line.quantity)} ${p.unit}', style: theme.textTheme.titleMedium),
              ),
            ),
            IconButton.outlined(onPressed: () => cart.step(p.id, 1), icon: const Icon(Icons.add, size: 18), visualDensity: VisualDensity.compact),
            const Spacer(),
            Column(crossAxisAlignment: CrossAxisAlignment.end, children: [
              if (priced != null) Text(session.money(priced.lineTotal), style: theme.textTheme.titleSmall),
              if (priced != null && (double.tryParse(priced.discountAmount) ?? 0) > 0)
                Text('− ${session.money(priced.discountAmount)} discount', style: TextStyle(color: Colors.green.shade700, fontSize: 12)),
            ]),
            const SizedBox(width: 8),
          ]),
          if (canDiscount)
            TextButton.icon(
              onPressed: () => _editDiscount(context, ref, title: 'Discount on ${p.name}', maxPct: session.settings.maxLineDiscountPct,
                  type: line.discountType, value: line.discountValue,
                  onSave: (t, v) => cart.setLineDiscount(p.id, t, v)),
              icon: const Icon(Icons.local_offer_outlined, size: 18),
              label: Text(line.hasDiscount
                  ? (line.discountType == 'percentage' ? 'Discount ${line.discountValue}%' : 'Discount ${session.money(line.discountValue)}')
                  : 'Add discount'),
            ),
        ]),
      ),
    );
  }

  Future<void> _editQuantity(BuildContext context, WidgetRef ref) async {
    final controller = TextEditingController(text: Fmt.qty(line.quantity));
    final value = await showDialog<String>(
      context: context,
      builder: (c) => AlertDialog(
        title: Text('Quantity (${line.product.unit})'),
        content: TextField(
          controller: controller,
          autofocus: true,
          keyboardType: TextInputType.numberWithOptions(decimal: line.product.allowsDecimal),
          inputFormatters: [FilteringTextInputFormatter.allow(RegExp(line.product.allowsDecimal ? r'^\d*\.?\d{0,3}' : r'^\d*'))],
        ),
        actions: [
          TextButton(onPressed: () => Navigator.pop(c), child: const Text('Cancel')),
          FilledButton(onPressed: () => Navigator.pop(c, controller.text), child: const Text('Save')),
        ],
      ),
    );
    if (value != null) ref.read(cartProvider.notifier).setQuantity(line.product.id, value);
  }
}

/// Fixed amount or percentage discount editor (limits are enforced by the server too).
Future<void> _editDiscount(BuildContext context, WidgetRef ref,
    {required String title, required double maxPct, String? type, String? value, required void Function(String?, String?) onSave}) async {
  var selected = type ?? 'percentage';
  final controller = TextEditingController(text: value ?? '');

  await showDialog<void>(
    context: context,
    builder: (c) => StatefulBuilder(
      builder: (c, setState) => AlertDialog(
        title: Text(title),
        content: Column(mainAxisSize: MainAxisSize.min, children: [
          SegmentedButton<String>(
            segments: const [ButtonSegment(value: 'percentage', label: Text('%')), ButtonSegment(value: 'fixed', label: Text('Amount'))],
            selected: {selected},
            onSelectionChanged: (s) => setState(() => selected = s.first),
          ),
          const SizedBox(height: 16),
          TextField(
            controller: controller,
            autofocus: true,
            keyboardType: const TextInputType.numberWithOptions(decimal: true),
            inputFormatters: [FilteringTextInputFormatter.allow(RegExp(r'^\d*\.?\d{0,3}'))],
            decoration: InputDecoration(
              labelText: selected == 'percentage' ? 'Percent' : 'Amount',
              helperText: selected == 'percentage' ? 'Maximum ${Fmt.qty('$maxPct')}%' : null,
            ),
          ),
        ]),
        actions: [
          TextButton(
            onPressed: () {
              onSave(null, null);
              Navigator.pop(c);
            },
            child: const Text('Remove'),
          ),
          FilledButton(
            onPressed: () {
              final v = double.tryParse(controller.text) ?? 0;
              if (selected == 'percentage' && v > maxPct) return; // keep dialog open
              onSave(selected, controller.text);
              Navigator.pop(c);
            },
            child: const Text('Apply'),
          ),
        ],
      ),
    ),
  );
}

/// Totals as calculated by the server, including the tax breakdown.
class QuoteSummary extends StatelessWidget {
  const QuoteSummary({super.key, required this.quote, required this.session});

  final OrderQuote quote;
  final Session session;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    Widget row(String label, String amount, {bool bold = false, Color? color}) => Padding(
          padding: const EdgeInsets.symmetric(vertical: 3),
          child: Row(children: [
            Expanded(child: Text(label, style: bold ? theme.textTheme.titleMedium : null)),
            Text(amount, style: (bold ? theme.textTheme.titleMedium : theme.textTheme.bodyMedium)?.copyWith(color: color, fontWeight: bold ? FontWeight.bold : null)),
          ]),
        );
    final has = (String v) => (double.tryParse(v) ?? 0) != 0;

    return Card(
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(children: [
          row('Subtotal', session.money(quote.subtotal)),
          if (has(quote.discountAmount)) row('Order discount', '− ${session.money(quote.discountAmount)}', color: Colors.green.shade700),
          if (has(quote.taxAmount)) ...[
            if (session.business.isGst && quote.interState) row('IGST', session.money(quote.igstTotal)),
            if (session.business.isGst && !quote.interState) ...[row('CGST', session.money(quote.cgstTotal)), row('SGST', session.money(quote.sgstTotal))],
            if (!session.business.isGst) row(session.settings.pricesIncludeTax ? 'Tax (included)' : 'Tax', session.money(quote.taxAmount)),
          ],
          if (has(quote.roundOff)) row('Round-off', session.money(quote.roundOff)),
          const Divider(height: 20),
          row('Total', session.money(quote.totalAmount), bold: true),
        ]),
      ),
    );
  }
}
