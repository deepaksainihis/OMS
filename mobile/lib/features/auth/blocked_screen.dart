import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';

import 'auth_controller.dart';

/// Shown when the business is suspended, unpaid or expired. Data is kept;
/// access returns as soon as the platform administrator restores it.
class BlockedScreen extends ConsumerWidget {
  const BlockedScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final session = ref.watch(authControllerProvider).value;
    final theme = Theme.of(context);
    final code = session?.access.code;

    final title = switch (code) {
      'TENANT_SUSPENDED' => 'Business suspended',
      'SUBSCRIPTION_PENDING_PAYMENT' => 'Awaiting activation',
      'SUBSCRIPTION_SUSPENDED' => 'Subscription suspended',
      _ => 'Subscription expired',
    };

    return Scaffold(
      body: SafeArea(
        child: Center(
          child: Padding(
            padding: const EdgeInsets.all(32),
            child: Column(mainAxisSize: MainAxisSize.min, children: [
              Icon(Icons.lock_clock_outlined, size: 64, color: theme.colorScheme.error),
              const SizedBox(height: 16),
              Text(title, style: theme.textTheme.headlineSmall, textAlign: TextAlign.center),
              const SizedBox(height: 8),
              Text(session?.access.message ?? '', textAlign: TextAlign.center),
              const SizedBox(height: 8),
              Text(
                session?.user.isOwner == true
                    ? 'Please contact the platform administrator to renew or restore access.'
                    : 'Please contact your business owner.',
                textAlign: TextAlign.center,
                style: theme.textTheme.bodySmall?.copyWith(color: theme.colorScheme.outline),
              ),
              const SizedBox(height: 24),
              FilledButton.tonalIcon(
                onPressed: () => ref.read(authControllerProvider.notifier).refresh(),
                icon: const Icon(Icons.refresh),
                label: const Text('Check again'),
              ),
              TextButton(onPressed: () => ref.read(authControllerProvider.notifier).logout(), child: const Text('Sign out')),
            ]),
          ),
        ),
      ),
    );
  }
}
