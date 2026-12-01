import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../features/auth/auth_controller.dart';
import 'network/api_client.dart';
import 'repositories.dart';
import 'storage/secure_store.dart';

final secureStoreProvider = Provider<SecureStore>((ref) => SecureStore());

final apiClientProvider = Provider<ApiClient>((ref) => ApiClient(
      store: ref.watch(secureStoreProvider),
      // Any 401 (expired / revoked token) sends the user back to login.
      onUnauthenticated: () => ref.read(authControllerProvider.notifier).sessionExpired(),
      // Business suspended / expired mid-session: reload the session → blocked screen.
      onAccessBlocked: () => ref.read(authControllerProvider.notifier).refresh(),
    ));

final authRepositoryProvider = Provider((ref) => AuthRepository(ref.watch(apiClientProvider)));
final catalogRepositoryProvider = Provider((ref) => CatalogRepository(ref.watch(apiClientProvider)));
final customerRepositoryProvider = Provider((ref) => CustomerRepository(ref.watch(apiClientProvider)));
final orderRepositoryProvider = Provider((ref) => OrderRepository(ref.watch(apiClientProvider)));
