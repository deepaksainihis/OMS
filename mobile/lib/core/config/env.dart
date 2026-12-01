/// Build-time configuration. Override per environment, e.g.
///
///   flutter run --dart-define=API_BASE_URL=http://192.168.1.20:8000/api/v1
///   flutter build apk --release --dart-define=API_BASE_URL=https://oms.example.com/api/v1
///
/// The default targets the Laravel dev server from the Android emulator
/// (10.0.2.2 is the host machine).
class Env {
  const Env._();

  static const String apiBaseUrl = String.fromEnvironment(
    'API_BASE_URL',
    defaultValue: 'http://10.0.2.2:8000/api/v1',
  );

  static const Duration connectTimeout = Duration(seconds: 15);
  static const Duration receiveTimeout = Duration(seconds: 30);
}
