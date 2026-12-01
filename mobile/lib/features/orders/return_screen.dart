import 'dart:async';

import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';

import '../../core/format.dart';
import '../../core/network/api_exception.dart';
import '../../core/providers.dart';
import '../../core/widgets/state_views.dart';
import '../auth/session_provider.dart';
import '../cart/cart_state.dart';
import '../payments/payment_sheet.dart';
import 'order_models.dart';

/// Partial / full return: choose quantities per item, restock or not, see the
/// exact refund from the server (preview), and optionally refund now.
class ReturnScreen extends ConsumerStatefulWidget {
  const ReturnScreen({super.key, required this.order});

  final Order order;

  @override
  ConsumerState<ReturnScreen> createState() => _ReturnScreenState();
}

class _ReturnScreenState extends ConsumerState<ReturnScreen> {
  late final Map<int, TextEditingController> _qty = {
    for (final i in widget.order.items.where((i) => i.returnable > 0)) i.id: TextEditingController(text: '0'),
  };
  late final Map<int, bool> _restock = {for (final id in _qty.keys) id: true};
  final _reason = TextEditingController();
  bool _refundNow = true;
  PaymentEntry? _refund;
  bool _busy = false;

  ({String refundTotal, String refundableNow, bool fullyReturned})? _preview;
  Object? _previewError;
  Timer? _debounce;

  @override
  void dispose() {
    _debounce?.cancel();
    for (final c in _qty.values) {
      c.dispose();
    }
    _reason.dispose();
    super.dispose();
  }

  List<Map<String, dynamic>> get _items => [
        for (final e in _qty.entries)
          if ((double.tryParse(e.value.text) ?? 0) > 0) {'order_item_id': e.key, 'quantity': e.value.text, 'restock': _restock[e.key] ?? true},
      ];

  void _changed() {
    setState(() {});
    _debounce?.cancel();
    _debounce = Timer(const Duration(milliseconds: 400), _loadPreview);
  }

  Future<void> _loadPreview() async {
    if (_items.isEmpty) {
      setState(() => _preview = null);
      return;
    }
    try {
      final preview = await ref.read(orderRepositoryProvider).returnPreview(widget.order.id, _items);
      if (mounted) {
        setState(() {
          _preview = preview;
          _previewError = null;
        });
      }
    } catch (e) {
      if (mounted) {
        setState(() {
          _preview = null;
          _previewError = e;
        });
      }
    }
  }

  Future<void> _chooseRefund() async {
    final session = ref.read(sessionProvider);
    final entry = await showPaymentSheet(context,
        title: 'Refund method', decimals: session.business.currencyDecimals, symbol: session.business.currencySymbol, submitLabel: 'Use this method');
    if (entry != null) setState(() => _refund = entry);
  }

  Future<void> _submit() async {
    final refundable = double.tryParse(_preview?.refundableNow ?? '') ?? 0;
    final wantsRefund = _refundNow && refundable > 0;
    if (wantsRefund && _refund == null) {
      await _chooseRefund();
      if (_refund == null) return;
    }

    setState(() => _busy = true);
    try {
      await ref.read(orderRepositoryProvider).createReturn(widget.order.id,
          items: _items, reason: _reason.text.trim(), refund: wantsRefund ? _refund : null);
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(const SnackBar(content: Text('Return recorded'), behavior: SnackBarBehavior.floating));
        Navigator.pop(context, true);
      }
    } catch (e) {
      if (mounted) showError(context, e);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final session = ref.watch(sessionProvider);
    final theme = Theme.of(context);
    final lines = widget.order.items.where((i) => i.returnable > 0).toList();
    final refundable = double.tryParse(_preview?.refundableNow ?? '') ?? 0;

    return Scaffold(
      appBar: AppBar(title: Text('Return · ${widget.order.orderNumber}')),
      body: ListView(padding: const EdgeInsets.all(12), children: [
        for (final item in lines)
          Card(
            child: Padding(
              padding: const EdgeInsets.all(12),
              child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                Text(item.productName, style: theme.textTheme.titleSmall),
                Text('Can return ${Fmt.qty(item.returnableQuantity)} ${item.unit} · paid ${session.money(item.lineTotal)} for ${Fmt.qty(item.quantity)}',
                    style: theme.textTheme.bodySmall),
                const SizedBox(height: 8),
                Row(children: [
                  SizedBox(
                    width: 140,
                    child: TextField(
                      controller: _qty[item.id],
                      keyboardType: TextInputType.numberWithOptions(decimal: session.settings.allowsDecimal(item.unit)),
                      inputFormatters: [FilteringTextInputFormatter.allow(RegExp(session.settings.allowsDecimal(item.unit) ? r'^\d*\.?\d{0,3}' : r'^\d*'))],
                      decoration: InputDecoration(labelText: 'Return qty', suffixText: item.unit, isDense: true,
                          errorText: (double.tryParse(_qty[item.id]!.text) ?? 0) > item.returnable ? 'Max ${Fmt.qty(item.returnableQuantity)}' : null),
                      onChanged: (_) => _changed(),
                    ),
                  ),
                  const Spacer(),
                  const Text('Back to stock'),
                  Switch(value: _restock[item.id] ?? true, onChanged: (v) => setState(() => _restock[item.id] = v)),
                ]),
              ]),
            ),
          ),
        const SizedBox(height: 8),
        TextField(controller: _reason, decoration: const InputDecoration(labelText: 'Reason (optional)'), maxLines: 2),
        const SizedBox(height: 12),
        Card(
          child: Padding(
            padding: const EdgeInsets.all(16),
            child: _items.isEmpty
                ? const Text('Enter the quantity to return for at least one item.')
                : _previewError != null
                    ? Text(_previewError is ApiException ? (_previewError as ApiException).detail : 'Cannot calculate the refund.',
                        style: TextStyle(color: theme.colorScheme.error))
                    : _preview == null
                        ? const LinearProgressIndicator()
                        : Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
                            Row(children: [
                              const Expanded(child: Text('Value of returned items')),
                              Text(session.money(_preview!.refundTotal), style: theme.textTheme.titleMedium),
                            ]),
                            if (refundable > 0) ...[
                              const SizedBox(height: 8),
                              SwitchListTile(
                                contentPadding: EdgeInsets.zero,
                                title: Text('Refund ${session.money(_preview!.refundableNow)} now'),
                                subtitle: Text(_refund == null ? 'Refund method: choose when confirming' : 'By ${_refund!.label}'),
                                value: _refundNow,
                                onChanged: (v) => setState(() => _refundNow = v),
                              ),
                              if (_refundNow) Align(alignment: Alignment.centerLeft, child: TextButton(onPressed: _chooseRefund, child: const Text('Choose refund method'))),
                            ] else
                              Text('Nothing was paid on this order, so no refund is due.', style: theme.textTheme.bodySmall),
                          ]),
          ),
        ),
        const SizedBox(height: 80),
      ]),
      bottomNavigationBar: SafeArea(
        child: Padding(
          padding: const EdgeInsets.all(12),
          child: FilledButton.icon(
            onPressed: _busy || _items.isEmpty || _preview == null ? null : _submit,
            icon: _busy ? const SizedBox.square(dimension: 20, child: CircularProgressIndicator(strokeWidth: 2)) : const Icon(Icons.assignment_return),
            label: const Text('Confirm return'),
            style: FilledButton.styleFrom(minimumSize: const Size.fromHeight(54)),
          ),
        ),
      ),
    );
  }
}
