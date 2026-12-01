/// The signed-in user, their business and the display rules sent by the
/// server (`/auth/me`). The server re-checks every rule; these are only
/// used to shape the UI.
class Session {
  const Session({required this.user, required this.business, required this.settings, required this.access, this.features = const {}});

  final SessionUser user;
  final Business business;
  final BusinessSettings settings;
  final AccessInfo access;

  /// Plan features of the current subscription, e.g. {'invoice': true}.
  final Map<String, bool> features;

  factory Session.fromJson(Map<String, dynamic> json) => Session(
        user: SessionUser.fromJson(json['user'] as Map<String, dynamic>),
        business: Business.fromJson(json['business'] as Map<String, dynamic>),
        settings: BusinessSettings.fromJson(json['settings'] as Map<String, dynamic>),
        access: AccessInfo.fromJson(json['access'] as Map<String, dynamic>),
        features: ((json['features'] as Map?) ?? const {}).map((k, v) => MapEntry('$k', v == true)),
      );

  bool can(String permission) => user.permissions.contains(permission);

  bool hasFeature(String feature) => features[feature] ?? false;

  bool get canShareInvoices => can('invoices.view') && hasFeature('invoice');

  String money(String? amount) => business.formatMoney(amount);
}

class SessionUser {
  const SessionUser({
    required this.id,
    required this.name,
    required this.username,
    required this.isOwner,
    required this.isGuest,
    required this.role,
    required this.permissions,
  });

  final int id;
  final String name;
  final String username;
  final bool isOwner;
  final bool isGuest;
  final String? role;
  final Set<String> permissions;

  factory SessionUser.fromJson(Map<String, dynamic> json) => SessionUser(
        id: json['id'] as int,
        name: json['name'] as String,
        username: json['username'] as String,
        isOwner: json['is_owner'] as bool? ?? false,
        isGuest: json['is_guest'] as bool? ?? false,
        role: json['role'] as String?,
        permissions: ((json['permissions'] as List?) ?? const []).map((e) => '$e').toSet(),
      );

  String get roleLabel => isGuest
      ? 'Guest'
      : (role ?? '').split('_').map((w) => w.isEmpty ? w : '${w[0].toUpperCase()}${w.substring(1)}').join(' ');
}

class Business {
  const Business({
    required this.name,
    required this.code,
    required this.currencyCode,
    required this.currencySymbol,
    required this.currencyDecimals,
    required this.taxMode,
  });

  final String name;
  final String code;
  final String currencyCode;
  final String currencySymbol;
  final int currencyDecimals;
  final String taxMode;

  factory Business.fromJson(Map<String, dynamic> json) => Business(
        name: json['name'] as String,
        code: json['code'] as String,
        currencyCode: json['currency_code'] as String,
        currencySymbol: json['currency_symbol'] as String? ?? json['currency_code'] as String,
        currencyDecimals: json['currency_decimals'] as int? ?? 2,
        taxMode: json['tax_mode'] as String? ?? 'none',
      );

  bool get isGst => taxMode == 'gst_india';

  String formatMoney(String? amount) {
    final value = double.tryParse(amount ?? '') ?? 0;
    final fixed = value.toStringAsFixed(currencyDecimals);
    final parts = fixed.split('.');
    final whole = parts[0].replaceAllMapped(RegExp(r'(\d)(?=(\d{3})+(?!\d))'), (m) => '${m[1]},');
    return '$currencySymbol ${parts.length > 1 ? '$whole.${parts[1]}' : whole}';
  }
}

class BusinessSettings {
  const BusinessSettings({required this.pricesIncludeTax, required this.maxLineDiscountPct, required this.maxOrderDiscountPct, this.decimalUnits = const {}});

  final bool pricesIncludeTax;
  final double maxLineDiscountPct;
  final double maxOrderDiscountPct;

  /// Units that accept decimal quantities (kg, l, …).
  final Set<String> decimalUnits;

  bool allowsDecimal(String unit) => decimalUnits.contains(unit);

  factory BusinessSettings.fromJson(Map<String, dynamic> json) => BusinessSettings(
        pricesIncludeTax: json['prices_include_tax'] as bool? ?? false,
        maxLineDiscountPct: double.tryParse('${json['max_line_discount_pct']}') ?? 100,
        maxOrderDiscountPct: double.tryParse('${json['max_order_discount_pct']}') ?? 100,
        decimalUnits: ((json['units'] as Map?) ?? const {})
            .entries
            .where((e) => (e.value as Map?)?['allows_decimal'] == true)
            .map((e) => '${e.key}')
            .toSet(),
      );
}

class AccessInfo {
  const AccessInfo({required this.code, required this.message, this.graceDaysLeft});

  final String code;
  final String message;
  final int? graceDaysLeft;

  factory AccessInfo.fromJson(Map<String, dynamic> json) => AccessInfo(
        code: json['code'] as String? ?? 'OK',
        message: json['message'] as String? ?? '',
        graceDaysLeft: json['grace_days_left'] as int?,
      );

  bool get allowed => code == 'OK' || code == 'SUBSCRIPTION_GRACE';
  bool get inGrace => code == 'SUBSCRIPTION_GRACE';
}
