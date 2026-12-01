import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';

import '../../core/format.dart';
import '../auth/session_provider.dart';
import '../cart/cart_controller.dart';
import 'product.dart';
import 'sell_screen.dart';

/// Product details + quantity selector. Decimal quantities (up to 3 places)
/// for weighed units such as kg / litre; whole numbers otherwise.
Future<void> showAddToCartSheet(BuildContext context, Product product) => showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      showDragHandle: true,
      builder: (_) => _AddToCartSheet(product: product),
    );

class _AddToCartSheet extends ConsumerStatefulWidget {
  const _AddToCartSheet({required this.product});

  final Product product;

  @override
  ConsumerState<_AddToCartSheet> createState() => _AddToCartSheetState();
}

class _AddToCartSheetState extends ConsumerState<_AddToCartSheet> {
  late final TextEditingController _qty;

  Product get p => widget.product;

  @override
  void initState() {
    super.initState();
    _qty = TextEditingController(text: '1');
  }

  @override
  void dispose() {
    _qty.dispose();
    super.dispose();
  }

  double get _value => double.tryParse(_qty.text) ?? 0;

  void _step(double delta) {
    final next = (_value + delta).clamp(0, 999999).toDouble();
    _qty.text = Fmt.qty(next.toString());
    setState(() {});
  }

  @override
  Widget build(BuildContext context) {
    final session = ref.watch(sessionProvider);
    final theme = Theme.of(context);
    final inCart = ref.watch(cartProvider).lines.where((l) => l.product.id == p.id).firstOrNull?.quantityValue ?? 0;
    final exceeds = _value + inCart > p.stockValue;
    final valid = _value > 0 && !exceeds;

    return Padding(
      padding: EdgeInsets.fromLTRB(20, 0, 20, MediaQuery.of(context).viewInsets.bottom + 20),
      child: Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.stretch, children: [
        Row(children: [
          ProductThumb(product: p, size: 72),
          const SizedBox(width: 16),
          Expanded(
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Text(p.name, style: theme.textTheme.titleMedium),
              Text('SKU ${p.sku}${p.categoryName != null ? ' · ${p.categoryName}' : ''}', style: theme.textTheme.bodySmall),
              const SizedBox(height: 4),
              Text('${session.money(p.sellingPrice)} / ${p.unit}${p.taxName != null ? ' · ${p.taxName}' : ''}',
                  style: theme.textTheme.titleSmall?.copyWith(color: theme.colorScheme.primary)),
              Text('Available: ${Fmt.qty(p.stock)} ${p.unit}${inCart > 0 ? ' (in cart: ${Fmt.qty('$inCart')})' : ''}', style: theme.textTheme.bodySmall),
            ]),
          ),
        ]),
        const SizedBox(height: 20),
        Row(children: [
          IconButton.filledTonal(onPressed: () => _step(-1), icon: const Icon(Icons.remove)),
          const SizedBox(width: 12),
          Expanded(
            child: TextField(
              controller: _qty,
              textAlign: TextAlign.center,
              style: theme.textTheme.titleLarge,
              keyboardType: TextInputType.numberWithOptions(decimal: p.allowsDecimal),
              inputFormatters: [FilteringTextInputFormatter.allow(RegExp(p.allowsDecimal ? r'^\d*\.?\d{0,3}' : r'^\d*'))],
              decoration: InputDecoration(suffixText: p.unit, labelText: 'Quantity'),
              onChanged: (_) => setState(() {}),
            ),
          ),
          const SizedBox(width: 12),
          IconButton.filledTonal(onPressed: () => _step(1), icon: const Icon(Icons.add)),
        ]),
        if (exceeds) ...[
          const SizedBox(height: 8),
          Text('Only ${Fmt.qty(p.stock)} ${p.unit} in stock.', style: TextStyle(color: theme.colorScheme.error)),
        ],
        const SizedBox(height: 20),
        FilledButton.icon(
          onPressed: valid
              ? () {
                  ref.read(cartProvider.notifier).add(p, Fmt.qty(_qty.text));
                  Navigator.pop(context);
                  ScaffoldMessenger.of(context).showSnackBar(SnackBar(
                    content: Text('${p.name} added to cart'),
                    behavior: SnackBarBehavior.floating,
                    duration: const Duration(seconds: 1),
                  ));
                }
              : null,
          icon: const Icon(Icons.add_shopping_cart),
          label: Text(valid ? 'Add · ${session.money(((double.tryParse(p.sellingPrice) ?? 0) * _value).toString())}' : 'Add to cart'),
          style: FilledButton.styleFrom(minimumSize: const Size.fromHeight(52)),
        ),
        const SizedBox(height: 4),
        Text('Final prices, discounts and tax are calculated by the server at checkout.',
            textAlign: TextAlign.center, style: theme.textTheme.bodySmall?.copyWith(color: theme.colorScheme.outline)),
      ]),
    );
  }
}
