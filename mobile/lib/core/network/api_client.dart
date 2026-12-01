import 'dart:convert';

import 'package:dio/dio.dart';

import '../config/env.dart';
import '../storage/secure_store.dart';
import 'api_exception.dart';

/// Thin wrapper around Dio for the OMS REST API.
///
/// * Adds the bearer token from secure storage to every request.
/// * Unwraps the `{ success, data, message, error_code }` envelope.
/// * Converts every failure into an [ApiException] (network errors included).
/// * Calls [onUnauthenticated] on 401 so the app can return to the login screen.
///
/// The client never sends a tenant id — the server derives the business from
/// the token.
class ApiClient {
  ApiClient({required SecureStore store, required this.onUnauthenticated, required this.onAccessBlocked, Dio? dio})
      : _store = store,
        _dio = dio ??
            Dio(BaseOptions(
              baseUrl: Env.apiBaseUrl,
              connectTimeout: Env.connectTimeout,
              receiveTimeout: Env.receiveTimeout,
              headers: {'Accept': 'application/json'},
            )) {
    _dio.interceptors.add(InterceptorsWrapper(
      onRequest: (options, handler) async {
        final token = await _store.readToken();
        if (token != null) options.headers['Authorization'] = 'Bearer $token';
        handler.next(options);
      },
    ));
  }

  final Dio _dio;
  final SecureStore _store;
  final void Function() onUnauthenticated;

  /// Called when the business becomes suspended / unpaid / expired mid-session.
  final void Function() onAccessBlocked;

  Future<dynamic> get(String path, {Map<String, dynamic>? query}) =>
      _send(() => _dio.get(path, queryParameters: _clean(query)));

  Future<dynamic> post(String path, {Object? body, Map<String, String>? headers}) =>
      _send(() => _dio.post(path, data: body, options: Options(headers: headers)));

  /// Downloads a binary file (e.g. an invoice PDF). Errors still arrive as the
  /// JSON envelope and are mapped to [ApiException].
  Future<List<int>> getBytes(String path, {Map<String, dynamic>? query}) async {
    try {
      final response = await _dio.get<List<int>>(path, queryParameters: _clean(query), options: Options(responseType: ResponseType.bytes));
      return response.data ?? const [];
    } on DioException catch (e) {
      final data = e.response?.data;
      if (data is List<int>) {
        // Decode the JSON error body so the user sees the server's message.
        try {
          final decoded = jsonDecode(utf8.decode(data));
          throw _map(DioException(requestOptions: e.requestOptions, response: Response(requestOptions: e.requestOptions, statusCode: e.response?.statusCode, data: decoded)));
        } on FormatException {
          // not JSON — fall through
        }
      }
      throw _map(e);
    }
  }

  /// Returns the full envelope (for paginated lists that need `meta`).
  Future<Map<String, dynamic>> getEnvelope(String path, {Map<String, dynamic>? query}) async {
    final response = await _raw(() => _dio.get(path, queryParameters: _clean(query)));
    return response;
  }

  Future<dynamic> _send(Future<Response<dynamic>> Function() call) async {
    final envelope = await _raw(call);
    return envelope['data'];
  }

  Future<Map<String, dynamic>> _raw(Future<Response<dynamic>> Function() call) async {
    try {
      final response = await call();
      final body = response.data;
      if (body is Map<String, dynamic>) return body;
      throw const ApiException(message: 'Unexpected response from server.', code: 'BAD_RESPONSE');
    } on DioException catch (e) {
      throw _map(e);
    }
  }

  ApiException _map(DioException e) {
    final response = e.response;
    if (response == null) {
      return const ApiException(
        message: 'Cannot reach the server. Check your internet connection and try again.',
        code: ApiException.network,
      );
    }

    final body = response.data;
    final status = response.statusCode;
    var message = 'Something went wrong (HTTP $status).';
    var code = 'HTTP_$status';
    final fieldErrors = <String, List<String>>{};

    if (body is Map) {
      message = (body['message'] as String?) ?? message;
      code = (body['error_code'] as String?) ?? code;
      final errors = body['errors'];
      if (errors is Map) {
        errors.forEach((k, v) => fieldErrors['$k'] = (v as List).map((m) => '$m').toList());
      }
    }

    // A failed login attempt is not an expired session.
    final isLoginCall = e.requestOptions.path.contains('auth/login') || e.requestOptions.path.contains('auth/guest-login');
    if (status == 401 && !isLoginCall) onUnauthenticated();
    if (status == 403 && ApiException.blockingCodes.contains(code) && !isLoginCall) onAccessBlocked();

    return ApiException(message: message, code: code, statusCode: status, fieldErrors: fieldErrors);
  }

  Map<String, dynamic>? _clean(Map<String, dynamic>? q) =>
      q == null ? null : (Map.of(q)..removeWhere((_, v) => v == null || (v is String && v.isEmpty)));
}
