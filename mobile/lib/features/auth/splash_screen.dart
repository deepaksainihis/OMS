import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';

import '../../core/widgets/state_views.dart';
import 'auth_controller.dart';

/// Start-up: validates the stored token. Offline at start-up → retry.
class SplashScreen extends ConsumerWidget {
  const SplashScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final auth = ref.watch(authControllerProvider);

    return Scaffold(
      body: SafeArea(
        child: auth.hasError
            ? ErrorView(error: auth.error!, onRetry: () => ref.read(authControllerProvider.notifier).refresh())
            : const LoadingView(message: 'Loading…'),
      ),
    );
  }
}
