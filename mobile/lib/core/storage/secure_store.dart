import 'package:flutter_secure_storage/flutter_secure_storage.dart';

/// Encrypted on-device storage (Android Keystore) for the API token.
/// Passwords and PINs are never stored. The business code is remembered
/// only as a convenience for the login form — it is not a security mechanism.
class SecureStore {
  SecureStore([FlutterSecureStorage? storage]) : _storage = storage ?? const FlutterSecureStorage();

  final FlutterSecureStorage _storage;

  static const _tokenKey = 'api_token';
  static const _businessCodeKey = 'business_code';

  Future<String?> readToken() => _storage.read(key: _tokenKey);
  Future<void> writeToken(String token) => _storage.write(key: _tokenKey, value: token);
  Future<void> deleteToken() => _storage.delete(key: _tokenKey);

  Future<String?> readBusinessCode() => _storage.read(key: _businessCodeKey);
  Future<void> writeBusinessCode(String code) => _storage.write(key: _businessCodeKey, value: code);
}
