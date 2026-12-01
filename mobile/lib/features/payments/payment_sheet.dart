import 'package:flutter/services.dart';
import 'package:intl/intl.dart';
import 'package:material_ui/material_ui.dart';

import '../cart/cart_state.dart';

/// Opens the cash / cheque / online entry sheet.
///
/// * [maxAmount] given → an amount field (defaulting to it, never above it).
/// * [maxAmount] null  → refund mode: only the method and its reference; the
///   server calculates the refund amount.
Future<PaymentEntry?> showPaymentSheet(
  BuildContext context, {
  required String title,
  required int decimals,
  required String symbol,
  double? maxAmount,
  String submitLabel = 'Add payment',
}) =>
    showModalBottomSheet<PaymentEntry>(
      context: context,
      isScrollControlled: true,
      showDragHandle: true,
      builder: (_) => _PaymentSheet(title: title, maxAmount: maxAmount, decimals: decimals, symbol: symbol, submitLabel: submitLabel),
    );

class _PaymentSheet extends StatefulWidget {
  const _PaymentSheet({required this.title, required this.maxAmount, required this.decimals, required this.symbol, required this.submitLabel});

  final String title;
  final double? maxAmount;
  final int decimals;
  final String symbol;
  final String submitLabel;

  @override
  State<_PaymentSheet> createState() => _PaymentSheetState();
}

class _PaymentSheetState extends State<_PaymentSheet> {
  final _form = GlobalKey<FormState>();
  late final _amount = TextEditingController(text: widget.maxAmount?.toStringAsFixed(widget.decimals) ?? '');
  final _reference = TextEditingController();
  final _bank = TextEditingController();
  String _method = 'cash';
  String _channel = 'upi';
  DateTime _chequeDate = DateTime.now();

  bool get _refundMode => widget.maxAmount == null;

  @override
  void dispose() {
    _amount.dispose();
    _reference.dispose();
    _bank.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: EdgeInsets.fromLTRB(20, 0, 20, MediaQuery.of(context).viewInsets.bottom + 20),
      child: Form(
        key: _form,
        child: SingleChildScrollView(
          child: Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.stretch, children: [
            Text(widget.title, style: Theme.of(context).textTheme.titleLarge),
            const SizedBox(height: 16),
            SegmentedButton<String>(
              segments: const [
                ButtonSegment(value: 'cash', label: Text('Cash'), icon: Icon(Icons.payments_outlined)),
                ButtonSegment(value: 'online', label: Text('Online'), icon: Icon(Icons.phone_android)),
                ButtonSegment(value: 'cheque', label: Text('Cheque'), icon: Icon(Icons.description_outlined)),
              ],
              selected: {_method},
              onSelectionChanged: (s) => setState(() => _method = s.first),
            ),
            if (!_refundMode) ...[
              const SizedBox(height: 16),
              TextFormField(
                controller: _amount,
                decoration: InputDecoration(labelText: 'Amount', prefixText: '${widget.symbol} '),
                keyboardType: const TextInputType.numberWithOptions(decimal: true),
                inputFormatters: [FilteringTextInputFormatter.allow(RegExp(r'^\d*\.?\d{0,3}'))],
                validator: (v) {
                  final a = double.tryParse(v ?? '') ?? 0;
                  if (a <= 0) return 'Enter an amount';
                  if (a > widget.maxAmount! + 0.0001) return 'More than the amount due';
                  return null;
                },
              ),
            ],
            if (_method == 'online') ...[
              const SizedBox(height: 12),
              DropdownButtonFormField<String>(
                initialValue: _channel,
                decoration: const InputDecoration(labelText: 'Channel'),
                items: const [
                  DropdownMenuItem(value: 'upi', child: Text('UPI')),
                  DropdownMenuItem(value: 'card', child: Text('Card')),
                  DropdownMenuItem(value: 'bank_transfer', child: Text('Bank transfer')),
                  DropdownMenuItem(value: 'other', child: Text('Other')),
                ],
                onChanged: (v) => setState(() => _channel = v ?? 'upi'),
              ),
            ],
            if (_method != 'cash') ...[
              const SizedBox(height: 12),
              TextFormField(
                controller: _reference,
                decoration: InputDecoration(labelText: _method == 'cheque' ? 'Cheque number *' : 'Transaction reference *'),
                validator: (v) => (v == null || v.trim().isEmpty) ? 'Required for ${_method == 'cheque' ? 'cheques' : 'online payments'}' : null,
              ),
            ],
            if (_method == 'cheque') ...[
              const SizedBox(height: 12),
              TextFormField(controller: _bank, decoration: const InputDecoration(labelText: 'Bank *'), validator: (v) => (v == null || v.trim().isEmpty) ? 'Bank is required' : null),
              const SizedBox(height: 12),
              OutlinedButton.icon(
                onPressed: () async {
                  final picked = await showDatePicker(context: context, initialDate: _chequeDate, firstDate: DateTime.now().subtract(const Duration(days: 90)), lastDate: DateTime.now().add(const Duration(days: 180)));
                  if (picked != null) setState(() => _chequeDate = picked);
                },
                icon: const Icon(Icons.event),
                label: Text('Cheque date: ${DateFormat('dd MMM yyyy').format(_chequeDate)}'),
              ),
            ],
            const SizedBox(height: 20),
            FilledButton(
              onPressed: () {
                if (!_form.currentState!.validate()) return;
                Navigator.pop(
                  context,
                  PaymentEntry(
                    method: _method,
                    amount: _refundMode ? '0' : _amount.text,
                    channel: _method == 'online' ? _channel : null,
                    reference: _method == 'cash' ? null : _reference.text.trim(),
                    chequeBank: _method == 'cheque' ? _bank.text.trim() : null,
                    chequeDate: _method == 'cheque' ? DateFormat('yyyy-MM-dd').format(_chequeDate) : null,
                  ),
                );
              },
              style: FilledButton.styleFrom(minimumSize: const Size.fromHeight(50)),
              child: Text(widget.submitLabel),
            ),
          ]),
        ),
      ),
    );
  }
}
