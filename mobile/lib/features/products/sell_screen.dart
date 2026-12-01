import 'dart:async';

import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:material_ui/material_ui.dart';

import '../../core/providers.dart';
import '../../core/repositories.dart';
import '../../core/widgets/state_views.dart';
import '../auth/session_provider.dart';
import '../cart/cart_controller.dart';
import 'add_to_cart_sheet.dart';
import 'product.dart';

typedef _Query = ({String search, int? categoryId});

final _queryProvider = NotifierProvider<_QueryController, _Query>(_QueryController.new);

class _QueryController extends Notifier<_Query> {
  @override
  _Query build() => (search: '', categoryId: null);
  void setSearch(String s) => state = (search: s, categoryId: state.categoryId);
  void setCategory(int? id) => state = (search: state.search, categoryId: id);
}

final _productsProvider = FutureProvider.autoDispose<PagedResult<Product>>((ref) {
  final q = ref.watch(_queryProvider);
  return ref.watch(catalogRepositoryProvider).search(query: q.search, categoryId: q.categoryId);
});

final _categoriesProvider = FutureProvider.autoDispose((ref) => ref.watch(catalogRepositoryProvider).categories());

/// Product search by name / SKU / barcode, category filter and scanning.
class SellScreen extends ConsumerStatefulWidget {
  const SellScreen({super.key});

  @override
  ConsumerState<SellScreen> createState() => _SellScreenState();
}

class _SellScreenState extends ConsumerState<SellScreen> {
  final _search = TextEditingController();
  Timer? _debounce;

  @override
  void dispose() {
    _debounce?.cancel();
    _search.dispose();
    super.dispose();
  }

  void _onSearch(String value) {
    _debounce?.cancel();
    _debounce = Timer(const Duration(milliseconds: 350), () => ref.read(_queryProvider.notifier).setSearch(value.trim()));
  }

  @override
  Widget build(BuildContext context) {
    final session = ref.watch(sessionProvider);
    final products = ref.watch(_productsProvider);
    final categories = ref.watch(_categoriesProvider);
    final query = ref.watch(_queryProvider);
    final cart = ref.watch(cartProvider);

    return Scaffold(
      body: Column(children: [
        Padding(
          padding: const EdgeInsets.fromLTRB(16, 12, 16, 8),
          child: TextField(
            controller: _search,
            onChanged: _onSearch,
            decoration: InputDecoration(
              hintText: 'Search name, SKU or barcode',
              prefixIcon: const Icon(Icons.search),
              suffixIcon: IconButton(
                tooltip: 'Scan barcode / QR',
                icon: const Icon(Icons.qr_code_scanner),
                onPressed: () => context.push('/scan'),
              ),
            ),
          ),
        ),
        SizedBox(
          height: 48,
          child: categories.maybeWhen(
            data: (list) => ListView(scrollDirection: Axis.horizontal, padding: const EdgeInsets.symmetric(horizontal: 12), children: [
              Padding(
                padding: const EdgeInsets.symmetric(horizontal: 4),
                child: ChoiceChip(label: const Text('All'), selected: query.categoryId == null, onSelected: (_) => ref.read(_queryProvider.notifier).setCategory(null)),
              ),
              for (final c in list)
                Padding(
                  padding: const EdgeInsets.symmetric(horizontal: 4),
                  child: ChoiceChip(label: Text(c.name), selected: query.categoryId == c.id, onSelected: (_) => ref.read(_queryProvider.notifier).setCategory(c.id)),
                ),
            ]),
            orElse: () => const SizedBox.shrink(),
          ),
        ),
        Expanded(
          child: products.when(
            loading: () => const LoadingView(),
            error: (e, _) => ErrorView(error: e, onRetry: () => ref.invalidate(_productsProvider)),
            data: (page) => page.items.isEmpty
                ? const EmptyView(icon: Icons.search_off, title: 'No products found', message: 'Try another name, SKU or scan the barcode.')
                : RefreshIndicator(
                    onRefresh: () => ref.refresh(_productsProvider.future),
                    child: ListView.separated(
                      padding: const EdgeInsets.fromLTRB(8, 4, 8, 96),
                      itemCount: page.items.length,
                      separatorBuilder: (_, _) => const Divider(height: 1),
                      itemBuilder: (context, i) {
                        final p = page.items[i];
                        final inCart = cart.lines.where((l) => l.product.id == p.id).firstOrNull;
                        return ListTile(
                          leading: ProductThumb(product: p),
                          title: Text(p.name, maxLines: 2, overflow: TextOverflow.ellipsis),
                          subtitle: Text('${p.sku} · ${p.inStock ? 'Stock ${_fmtQty(p.stock)} ${p.unit}' : 'Out of stock'}',
                              style: TextStyle(color: p.inStock ? (p.lowStock ? Colors.orange.shade800 : null) : Theme.of(context).colorScheme.error)),
                          trailing: Column(mainAxisAlignment: MainAxisAlignment.center, crossAxisAlignment: CrossAxisAlignment.end, children: [
                            Text(session.money(p.sellingPrice), style: const TextStyle(fontWeight: FontWeight.w600)),
                            if (inCart != null) Text('In cart: ${_fmtQty(inCart.quantity)}', style: TextStyle(fontSize: 12, color: Theme.of(context).colorScheme.primary)),
                          ]),
                          enabled: p.inStock,
                          onTap: () => showAddToCartSheet(context, p),
                        );
                      },
                    ),
                  ),
          ),
        ),
      ]),
      floatingActionButton: cart.isEmpty
          ? null
          : FloatingActionButton.extended(
              onPressed: () => context.push('/cart'),
              icon: const Icon(Icons.shopping_cart_checkout),
              label: Text('Cart · ${cart.itemCount} item${cart.itemCount == 1 ? '' : 's'}'),
            ),
    );
  }

  String _fmtQty(String q) => (double.tryParse(q) ?? 0).toStringAsFixed(3).replaceFirst(RegExp(r'\.?0+$'), '');
}

class ProductThumb extends StatelessWidget {
  const ProductThumb({super.key, required this.product, this.size = 48});

  final Product product;
  final double size;

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;
    return ClipRRect(
      borderRadius: BorderRadius.circular(8),
      child: Container(
        width: size,
        height: size,
        color: scheme.surfaceContainerHighest,
        child: product.imageUrl == null
            ? Icon(Icons.inventory_2_outlined, color: scheme.outline)
            : Image.network(product.imageUrl!, fit: BoxFit.cover, errorBuilder: (_, _, _) => Icon(Icons.broken_image_outlined, color: scheme.outline)),
      ),
    );
  }
}
