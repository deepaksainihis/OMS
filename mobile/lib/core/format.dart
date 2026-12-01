import 'package:intl/intl.dart';

/// Display helpers. Amounts arrive from the server as decimal strings already
/// calculated and rounded — the app only formats them.
class Fmt {
  const Fmt._();

  static String money(String? amount, {required String symbol, required int decimals}) {
    final value = double.tryParse(amount ?? '') ?? 0;
    return NumberFormat.currency(symbol: '$symbol ', decimalDigits: decimals).format(value).trim();
  }

  /// 2.500 → "2.5", 3.000 → "3"
  static String qty(String? quantity) {
    final value = double.tryParse(quantity ?? '') ?? 0;
    final text = value.toStringAsFixed(3);
    return text.replaceFirst(RegExp(r'\.?0+$'), '');
  }

  static String dateTime(String? iso) {
    final date = DateTime.tryParse(iso ?? '');
    return date == null ? '—' : DateFormat('dd MMM yyyy, HH:mm').format(date.toLocal());
  }

  static String time(String? iso) {
    final date = DateTime.tryParse(iso ?? '');
    return date == null ? '' : DateFormat('HH:mm').format(date.toLocal());
  }
}
