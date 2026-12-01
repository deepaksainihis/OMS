import 'dart:io';

import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';
import 'package:path_provider/path_provider.dart';
import 'package:share_plus/share_plus.dart';

import '../../core/providers.dart';
import '../../core/widgets/state_views.dart';
import '../auth/session_provider.dart';
import 'order_models.dart';

/// Downloads the order's invoice PDF and opens the Android share sheet
/// (WhatsApp, email, print, save to Files …). Shown only when the user may
/// view invoices and the business's plan includes them.
class InvoiceShareButton extends ConsumerStatefulWidget {
  const InvoiceShareButton({super.key, required this.order, this.filled = false});

  final Order order;
  final bool filled;

  @override
  ConsumerState<InvoiceShareButton> createState() => _InvoiceShareButtonState();
}

class _InvoiceShareButtonState extends ConsumerState<InvoiceShareButton> {
  bool _busy = false;

  Future<void> _share() async {
    setState(() => _busy = true);
    try {
      final bytes = await ref.read(orderRepositoryProvider).invoicePdf(widget.order.id);
      final dir = await getTemporaryDirectory();
      final file = File('${dir.path}/invoice-${widget.order.orderNumber}.pdf');
      await file.writeAsBytes(bytes, flush: true);

      final session = ref.read(sessionProvider);
      await SharePlus.instance.share(ShareParams(
        files: [XFile(file.path, mimeType: 'application/pdf')],
        subject: 'Invoice for order ${widget.order.orderNumber}',
        text: '${session.business.name} — invoice for order ${widget.order.orderNumber} (${session.money(widget.order.totalAmount)})',
      ));
    } catch (e) {
      if (mounted) showError(context, e);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    if (!ref.watch(sessionProvider).canShareInvoices) return const SizedBox.shrink();

    final icon = _busy
        ? const SizedBox.square(dimension: 18, child: CircularProgressIndicator(strokeWidth: 2))
        : const Icon(Icons.picture_as_pdf_outlined);
    const label = Text('Share invoice');

    return widget.filled
        ? FilledButton.tonalIcon(onPressed: _busy ? null : _share, icon: icon, label: label, style: FilledButton.styleFrom(minimumSize: const Size.fromHeight(48)))
        : IconButton(tooltip: 'Share invoice', onPressed: _busy ? null : _share, icon: icon);
  }
}
