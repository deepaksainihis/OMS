import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:material_ui/material_ui.dart';
import 'package:mobile_scanner/mobile_scanner.dart';

import '../../core/network/api_exception.dart';
import '../../core/providers.dart';
import '../../core/widgets/state_views.dart';
import 'add_to_cart_sheet.dart';

/// Barcode / QR scanner. Each detected code is looked up on the server
/// (exact barcode or SKU match within this business) and opens the
/// add-to-cart sheet. Keeps scanning for the next item afterwards.
class ScannerScreen extends ConsumerStatefulWidget {
  const ScannerScreen({super.key});

  @override
  ConsumerState<ScannerScreen> createState() => _ScannerScreenState();
}

class _ScannerScreenState extends ConsumerState<ScannerScreen> {
  final _controller = MobileScannerController(detectionSpeed: DetectionSpeed.noDuplicates);
  bool _busy = false;
  String? _lastCode;

  @override
  void dispose() {
    _controller.dispose();
    super.dispose();
  }

  Future<void> _onDetect(BarcodeCapture capture) async {
    final code = capture.barcodes.map((b) => b.rawValue).whereType<String>().firstOrNull?.trim();
    if (_busy || code == null || code.isEmpty) return;

    setState(() {
      _busy = true;
      _lastCode = code;
    });
    await _controller.stop();

    try {
      final product = await ref.read(catalogRepositoryProvider).lookup(code);
      if (!mounted) return;
      await showAddToCartSheet(context, product);
    } on ApiException catch (e) {
      if (mounted) showError(context, e.code == 'PRODUCT_NOT_FOUND' ? ApiException(message: 'No product found for "$code".', code: e.code) : e);
    } finally {
      if (mounted) {
        setState(() => _busy = false);
        await _controller.start();
      }
    }
  }

  Future<void> _manualEntry() async {
    final controller = TextEditingController();
    final code = await showDialog<String>(
      context: context,
      builder: (c) => AlertDialog(
        title: const Text('Enter barcode or SKU'),
        content: TextField(controller: controller, autofocus: true, decoration: const InputDecoration(labelText: 'Code')),
        actions: [
          TextButton(onPressed: () => Navigator.pop(c), child: const Text('Cancel')),
          FilledButton(onPressed: () => Navigator.pop(c, controller.text), child: const Text('Find')),
        ],
      ),
    );
    if (code != null && code.trim().isNotEmpty) {
      await _onDetect(BarcodeCapture(barcodes: [Barcode(rawValue: code.trim())]));
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: const Text('Scan product'),
        actions: [
          IconButton(tooltip: 'Torch', onPressed: () => _controller.toggleTorch(), icon: const Icon(Icons.flashlight_on_outlined)),
          IconButton(tooltip: 'Type code', onPressed: _manualEntry, icon: const Icon(Icons.keyboard_outlined)),
          IconButton(tooltip: 'Cart', onPressed: () => context.push('/cart'), icon: const Icon(Icons.shopping_cart_outlined)),
        ],
      ),
      body: Stack(children: [
        MobileScanner(
          controller: _controller,
          onDetect: _onDetect,
          errorBuilder: (context, error) => EmptyView(
            icon: Icons.no_photography_outlined,
            title: 'Camera not available',
            message: 'Allow camera access in Android settings, or type the code instead.',
            action: FilledButton.tonal(onPressed: _manualEntry, child: const Text('Type code')),
          ),
        ),
        Center(
          child: Container(
            width: 260,
            height: 160,
            decoration: BoxDecoration(border: Border.all(color: Colors.white, width: 3), borderRadius: BorderRadius.circular(16)),
          ),
        ),
        Positioned(
          left: 16,
          right: 16,
          bottom: 24,
          child: Card(
            child: Padding(
              padding: const EdgeInsets.all(12),
              child: Row(children: [
                if (_busy) const SizedBox.square(dimension: 20, child: CircularProgressIndicator(strokeWidth: 2)) else const Icon(Icons.qr_code_2),
                const SizedBox(width: 12),
                Expanded(child: Text(_busy ? 'Looking up $_lastCode…' : 'Point the camera at a barcode or QR code')),
              ]),
            ),
          ),
        ),
      ]),
    );
  }
}
