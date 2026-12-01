/// Error returned by the OMS API (or a network failure), with the stable
/// `error_code` from the server so the UI can react precisely.
class ApiException implements Exception {
  const ApiException({
    required this.message,
    required this.code,
    this.statusCode,
    this.fieldErrors = const {},
  });

  final String message;
  final String code;
  final int? statusCode;
  final Map<String, List<String>> fieldErrors;

  static const network = 'NETWORK_ERROR';
  static const unauthenticated = 'UNAUTHENTICATED';

  /// Access codes that mean the business cannot operate right now.
  static const blockingCodes = {
    'TENANT_SUSPENDED',
    'SUBSCRIPTION_PENDING_PAYMENT',
    'SUBSCRIPTION_SUSPENDED',
    'SUBSCRIPTION_EXPIRED',
  };

  bool get isNetwork => code == network;
  bool get isUnauthenticated => code == unauthenticated || statusCode == 401;
  bool get isAccessBlocked => blockingCodes.contains(code);

  /// First validation message, if any (for showing under a form).
  String get detail {
    if (fieldErrors.isEmpty) return message;
    return fieldErrors.values.expand((e) => e).first;
  }

  @override
  String toString() => 'ApiException($code, $statusCode): $message';
}
