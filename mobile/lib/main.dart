import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';

import 'app/router.dart';

void main() {
  runApp(const ProviderScope(child: OmsApp()));
}

class OmsApp extends ConsumerWidget {
  const OmsApp({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final router = ref.watch(routerProvider);
    const seed = Color(0xFF0E9F6E); // matches the Business Portal (emerald)

    ThemeData theme(Brightness brightness) => ThemeData(
          colorScheme: ColorScheme.fromSeed(seedColor: seed, brightness: brightness),
          useMaterial3: true,
          inputDecorationTheme: const InputDecorationTheme(border: OutlineInputBorder()),
          visualDensity: VisualDensity.standard,
        );

    return MaterialApp.router(
      title: 'OMS',
      debugShowCheckedModeBanner: false,
      theme: theme(Brightness.light),
      darkTheme: theme(Brightness.dark),
      routerConfig: router,
    );
  }
}
