import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:material_ui/material_ui.dart';

import '../features/auth/auth_controller.dart';
import '../features/auth/blocked_screen.dart';
import '../features/auth/login_screen.dart';
import '../features/auth/splash_screen.dart';
import '../features/cart/cart_screen.dart';
import '../features/checkout/checkout_screen.dart';
import '../features/checkout/order_success_screen.dart';
import '../features/customers/customer_picker_screen.dart';
import '../features/dashboard/dashboard_screen.dart';
import '../features/home/home_shell.dart';
import '../features/orders/order_detail_screen.dart';
import '../features/orders/order_models.dart';
import '../features/orders/return_screen.dart';
import '../features/orders/orders_screen.dart';
import '../features/products/scanner_screen.dart';
import '../features/products/sell_screen.dart';

/// Routes + guards:
///  * signed out           → /login
///  * business blocked     → /blocked (suspended / unpaid / expired)
///  * signed in            → app (bottom navigation shell)
final routerProvider = Provider<GoRouter>((ref) {
  final refresh = ValueNotifier(0);
  ref.listen(authControllerProvider, (_, _) => refresh.value++);
  ref.onDispose(refresh.dispose);

  return GoRouter(
    initialLocation: '/',
    refreshListenable: refresh,
    redirect: (context, state) {
      final auth = ref.read(authControllerProvider);
      final location = state.matchedLocation;

      if (auth.isLoading || auth.hasError) return location == '/' ? null : '/';

      final session = auth.value;
      if (session == null) return location == '/login' ? null : '/login';
      if (!session.access.allowed) return location == '/blocked' ? null : '/blocked';
      if (location == '/' || location == '/login' || location == '/blocked') return '/home';
      return null;
    },
    routes: [
      GoRoute(path: '/', builder: (_, _) => const SplashScreen()),
      GoRoute(path: '/login', builder: (_, _) => const LoginScreen()),
      GoRoute(path: '/blocked', builder: (_, _) => const BlockedScreen()),
      StatefulShellRoute.indexedStack(
        builder: (_, _, shell) => HomeShell(shell: shell),
        branches: [
          StatefulShellBranch(routes: [GoRoute(path: '/home', builder: (_, _) => const DashboardScreen())]),
          StatefulShellBranch(routes: [GoRoute(path: '/sell', builder: (_, _) => const SellScreen())]),
          StatefulShellBranch(routes: [GoRoute(path: '/orders', builder: (_, _) => const OrdersScreen())]),
        ],
      ),
      GoRoute(path: '/scan', builder: (_, _) => const ScannerScreen()),
      GoRoute(path: '/cart', builder: (_, _) => const CartScreen()),
      GoRoute(path: '/customers/pick', builder: (_, _) => const CustomerPickerScreen()),
      GoRoute(path: '/checkout', builder: (_, _) => const CheckoutScreen()),
      GoRoute(
        path: '/order-success/:id',
        builder: (_, state) => OrderSuccessScreen(orderId: int.parse(state.pathParameters['id']!)),
      ),
      GoRoute(
        path: '/order/:id',
        builder: (_, state) => OrderDetailScreen(orderId: int.parse(state.pathParameters['id']!)),
      ),
      GoRoute(
        path: '/order/:id/return',
        builder: (_, state) => ReturnScreen(order: state.extra! as Order),
      ),
    ],
  );
});
