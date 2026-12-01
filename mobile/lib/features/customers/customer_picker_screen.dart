import 'dart:async';

import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:material_ui/material_ui.dart';

import '../../core/network/api_exception.dart';
import '../../core/providers.dart';
import '../../core/widgets/state_views.dart';
import '../auth/session_provider.dart';
import '../cart/cart_controller.dart';
import 'customer.dart';

final _searchProvider = NotifierProvider<_Search, String>(_Search.new);

class _Search extends Notifier<String> {
  @override
  String build() => '';
  void set(String v) => state = v;
}

final _customersProvider = FutureProvider.autoDispose<List<Customer>>(
  (ref) => ref.watch(customerRepositoryProvider).search(ref.watch(_searchProvider)),
);

/// Choose an existing customer, walk-in, or add a new one (if permitted).
class CustomerPickerScreen extends ConsumerStatefulWidget {
  const CustomerPickerScreen({super.key});

  @override
  ConsumerState<CustomerPickerScreen> createState() => _CustomerPickerScreenState();
}

class _CustomerPickerScreenState extends ConsumerState<CustomerPickerScreen> {
  Timer? _debounce;

  @override
  void dispose() {
    _debounce?.cancel();
    super.dispose();
  }

  void _select(Customer customer) {
    ref.read(cartProvider.notifier).setCustomer(customer.isWalkIn ? null : customer);
    context.pop();
  }

  Future<void> _addCustomer() async {
    final created = await showModalBottomSheet<Customer>(context: context, isScrollControlled: true, showDragHandle: true, builder: (_) => const _NewCustomerSheet());
    if (created != null) _select(created);
  }

  @override
  Widget build(BuildContext context) {
    final customers = ref.watch(_customersProvider);
    final canCreate = ref.watch(sessionProvider).can('customers.create');

    return Scaffold(
      appBar: AppBar(title: const Text('Choose customer')),
      body: Column(children: [
        Padding(
          padding: const EdgeInsets.all(12),
          child: TextField(
            autofocus: true,
            decoration: const InputDecoration(hintText: 'Search name, mobile or email', prefixIcon: Icon(Icons.search)),
            onChanged: (v) {
              _debounce?.cancel();
              _debounce = Timer(const Duration(milliseconds: 350), () => ref.read(_searchProvider.notifier).set(v.trim()));
            },
          ),
        ),
        Expanded(
          child: customers.when(
            loading: () => const LoadingView(),
            error: (e, _) => ErrorView(error: e, onRetry: () => ref.invalidate(_customersProvider)),
            data: (list) => list.isEmpty
                ? EmptyView(
                    icon: Icons.person_search_outlined,
                    title: 'No customers found',
                    action: canCreate ? FilledButton.tonal(onPressed: _addCustomer, child: const Text('Add new customer')) : null,
                  )
                : ListView.builder(
                    itemCount: list.length,
                    itemBuilder: (_, i) {
                      final c = list[i];
                      return ListTile(
                        leading: CircleAvatar(child: Icon(c.isWalkIn ? Icons.directions_walk : Icons.person_outline)),
                        title: Text(c.name),
                        subtitle: c.subtitle.isEmpty ? null : Text(c.subtitle),
                        onTap: () => _select(c),
                      );
                    },
                  ),
          ),
        ),
      ]),
      floatingActionButton: canCreate
          ? FloatingActionButton.extended(onPressed: _addCustomer, icon: const Icon(Icons.person_add_alt), label: const Text('New customer'))
          : null,
    );
  }
}

class _NewCustomerSheet extends ConsumerStatefulWidget {
  const _NewCustomerSheet();

  @override
  ConsumerState<_NewCustomerSheet> createState() => _NewCustomerSheetState();
}

class _NewCustomerSheetState extends ConsumerState<_NewCustomerSheet> {
  final _form = GlobalKey<FormState>();
  final _name = TextEditingController();
  final _mobile = TextEditingController();
  final _email = TextEditingController();
  final _state = TextEditingController();
  bool _busy = false;

  Future<void> _save() async {
    if (!_form.currentState!.validate()) return;
    setState(() => _busy = true);
    try {
      final customer = await ref.read(customerRepositoryProvider).create(
            name: _name.text.trim(),
            mobile: _mobile.text.trim().isEmpty ? null : _mobile.text.trim(),
            email: _email.text.trim().isEmpty ? null : _email.text.trim(),
            state: _state.text.trim().isEmpty ? null : _state.text.trim(),
          );
      if (mounted) Navigator.pop(context, customer);
    } on ApiException catch (e) {
      if (mounted) showError(context, e);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final gst = ref.watch(sessionProvider).business.isGst;
    return Padding(
      padding: EdgeInsets.fromLTRB(20, 0, 20, MediaQuery.of(context).viewInsets.bottom + 20),
      child: Form(
        key: _form,
        child: Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.stretch, children: [
          Text('New customer', style: Theme.of(context).textTheme.titleLarge),
          const SizedBox(height: 16),
          TextFormField(controller: _name, decoration: const InputDecoration(labelText: 'Name *'), textCapitalization: TextCapitalization.words,
              validator: (v) => (v == null || v.trim().isEmpty) ? 'Name is required' : null),
          const SizedBox(height: 12),
          TextFormField(controller: _mobile, decoration: const InputDecoration(labelText: 'Mobile'), keyboardType: TextInputType.phone),
          const SizedBox(height: 12),
          TextFormField(controller: _email, decoration: const InputDecoration(labelText: 'Email'), keyboardType: TextInputType.emailAddress),
          if (gst) ...[
            const SizedBox(height: 12),
            TextFormField(controller: _state, decoration: const InputDecoration(labelText: 'State', helperText: 'Different state from the shop → IGST')),
          ],
          const SizedBox(height: 20),
          FilledButton(onPressed: _busy ? null : _save, style: FilledButton.styleFrom(minimumSize: const Size.fromHeight(50)), child: const Text('Save customer')),
        ]),
      ),
    );
  }
}
