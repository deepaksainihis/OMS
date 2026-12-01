/// Build-time configuration.
///
/// Release builds talk to production by default:
///   flutter build apk --release                    -> https://oms.sdcreativetech.com/api/v1
/// Debug builds default to the local dev server from the Android emulator
/// (10.0.2.2 is the host machine). Override either with, e.g.:
///   flutter run --dart-define=API_BASE_URL=http://192.168.1.71:8088/api/v1
class Env {
  const Env._();

  static const String productionApiBaseUrl = 'https://oms.sdcreativetech.com/api/v1';
  static const String _devApiBaseUrl = 'http://10.0.2.2:8088/api/v1';

  static const String apiBaseUrl = String.fromEnvironment(
    'API_BASE_URL',
    defaultValue: bool.fromEnvironment('dart.vm.product') ? productionApiBaseUrl : _devApiBaseUrl,
  );

  static const Duration connectTimeout = Duration(seconds: 15);
  static const Duration receiveTimeout = Duration(seconds: 30);
}
