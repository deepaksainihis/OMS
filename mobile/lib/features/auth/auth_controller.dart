import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../core/network/api_exception.dart';
import '../../core/providers.dart';
import '../cart/cart_controller.dart';
import 'session.dart';

final authControllerProvider = AsyncNotifierProvider<AuthController, Session?>(AuthController.new);

/// Holds the current session. `null` = signed out.
///
/// On start-up the stored token is validated with `/auth/me`; an expired or
/// revoked token simply leads back to the login screen.
class AuthController extends AsyncNotifier<Session?> {
  static const _device = 'OMS Android';

  @override
  Future<Session?> build() async {
    final store = ref.read(secureStoreProvider);
    if (await store.readToken() == null) return null;

    try {
      return await ref.read(authRepositoryProvider).me();
    } on ApiException catch (e) {
      if (e.isUnauthenticated) {
        await store.deleteToken();
        return null;
      }
      rethrow; // e.g. offline at start-up → splash shows retry
    }
  }

  Future<void> login(String businessCode, String login, String password) => _signIn(
        businessCode,
        () => ref.read(authRepositoryProvider).login(businessCode: businessCode, login: login, password: password, device: _device),
      );

  Future<void> guestLogin(String businessCode, String pin) => _signIn(
        businessCode,
        () => ref.read(authRepositoryProvider).guestLogin(businessCode: businessCode, pin: pin, device: '$_device (guest)'),
      );

  Future<void> _signIn(String businessCode, Future<(String, Session)> Function() call) async {
    final (token, session) = await call(); // errors propagate to the login form
    final store = ref.read(secureStoreProvider);
    await store.writeToken(token);
    await store.writeBusinessCode(businessCode.trim().toUpperCase());
    ref.read(cartProvider.notifier).clear();
    state = AsyncData(session);
  }

  /// Re-reads the session (e.g. after the business was blocked / restored).
  Future<void> refresh() async {
    state = const AsyncLoading();
    state = await AsyncValue.guard(build);
  }

  Future<void> logout() async {
    try {
      await ref.read(authRepositoryProvider).logout();
    } catch (_) {
      // Signing out locally must work even when offline.
    }
    await _clear();
  }

  /// Called by the API client on any 401.
  Future<void> sessionExpired() async {
    if (state.value == null) return;
    await _clear();
  }

  Future<void> _clear() async {
    await ref.read(secureStoreProvider).deleteToken();
    ref.read(cartProvider.notifier).clear();
    state = const AsyncData(null);
  }
}
