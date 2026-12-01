import 'package:flutter_riverpod/flutter_riverpod.dart';

import 'auth_controller.dart';
import 'session.dart';

/// The current session inside the signed-in part of the app (router guarantees it).
final sessionProvider = Provider<Session>((ref) {
  final session = ref.watch(authControllerProvider).value;
  if (session == null) throw StateError('No active session');
  return session;
});
