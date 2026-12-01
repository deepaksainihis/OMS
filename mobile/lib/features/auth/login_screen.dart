import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';

import '../../core/network/api_exception.dart';
import '../../core/providers.dart';
import 'auth_controller.dart';

/// Employee login (business code + username / mobile / email + password)
/// and guest login (business code + PIN).
class LoginScreen extends ConsumerStatefulWidget {
  const LoginScreen({super.key});

  @override
  ConsumerState<LoginScreen> createState() => _LoginScreenState();
}

class _LoginScreenState extends ConsumerState<LoginScreen> {
  final _formKey = GlobalKey<FormState>();
  final _code = TextEditingController();
  final _login = TextEditingController();
  final _password = TextEditingController();
  final _pin = TextEditingController();
  bool _guest = false;
  bool _busy = false;
  bool _obscure = true;
  String? _error;

  @override
  void initState() {
    super.initState();
    ref.read(secureStoreProvider).readBusinessCode().then((code) {
      if (code != null && mounted && _code.text.isEmpty) setState(() => _code.text = code);
    });
  }

  @override
  void dispose() {
    for (final c in [_code, _login, _password, _pin]) {
      c.dispose();
    }
    super.dispose();
  }

  Future<void> _submit() async {
    if (!_formKey.currentState!.validate()) return;
    setState(() {
      _busy = true;
      _error = null;
    });

    final auth = ref.read(authControllerProvider.notifier);
    try {
      if (_guest) {
        await auth.guestLogin(_code.text.trim(), _pin.text.trim());
      } else {
        await auth.login(_code.text.trim(), _login.text.trim(), _password.text);
      }
    } on ApiException catch (e) {
      setState(() => _error = e.detail);
    } catch (_) {
      setState(() => _error = 'Sign-in failed. Please try again.');
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);

    return Scaffold(
      body: SafeArea(
        child: Center(
          child: SingleChildScrollView(
            padding: const EdgeInsets.all(24),
            child: ConstrainedBox(
              constraints: const BoxConstraints(maxWidth: 420),
              child: Form(
                key: _formKey,
                child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
                  Icon(Icons.storefront_rounded, size: 56, color: theme.colorScheme.primary),
                  const SizedBox(height: 12),
                  Text('OMS', textAlign: TextAlign.center, style: theme.textTheme.headlineMedium?.copyWith(fontWeight: FontWeight.bold)),
                  Text('Sign in to take orders', textAlign: TextAlign.center, style: theme.textTheme.bodyMedium?.copyWith(color: theme.colorScheme.outline)),
                  const SizedBox(height: 24),
                  SegmentedButton<bool>(
                    segments: const [
                      ButtonSegment(value: false, label: Text('Employee'), icon: Icon(Icons.badge_outlined)),
                      ButtonSegment(value: true, label: Text('Guest'), icon: Icon(Icons.person_outline)),
                    ],
                    selected: {_guest},
                    onSelectionChanged: (s) => setState(() {
                      _guest = s.first;
                      _error = null;
                    }),
                  ),
                  const SizedBox(height: 20),
                  TextFormField(
                    controller: _code,
                    decoration: const InputDecoration(labelText: 'Business code', prefixIcon: Icon(Icons.store_outlined)),
                    textCapitalization: TextCapitalization.characters,
                    textInputAction: TextInputAction.next,
                    validator: (v) => (v == null || v.trim().isEmpty) ? 'Enter your business code' : null,
                  ),
                  const SizedBox(height: 16),
                  if (!_guest) ...[
                    TextFormField(
                      controller: _login,
                      decoration: const InputDecoration(labelText: 'Username, mobile or email', prefixIcon: Icon(Icons.person_outline)),
                      keyboardType: TextInputType.emailAddress,
                      textInputAction: TextInputAction.next,
                      autofillHints: const [AutofillHints.username],
                      validator: (v) => (v == null || v.trim().isEmpty) ? 'Enter your username, mobile or email' : null,
                    ),
                    const SizedBox(height: 16),
                    TextFormField(
                      controller: _password,
                      obscureText: _obscure,
                      decoration: InputDecoration(
                        labelText: 'Password',
                        prefixIcon: const Icon(Icons.lock_outline),
                        suffixIcon: IconButton(
                          icon: Icon(_obscure ? Icons.visibility_outlined : Icons.visibility_off_outlined),
                          onPressed: () => setState(() => _obscure = !_obscure),
                        ),
                      ),
                      autofillHints: const [AutofillHints.password],
                      onFieldSubmitted: (_) => _submit(),
                      validator: (v) => (v == null || v.isEmpty) ? 'Enter your password' : null,
                    ),
                  ] else
                    TextFormField(
                      controller: _pin,
                      obscureText: true,
                      keyboardType: TextInputType.number,
                      inputFormatters: [FilteringTextInputFormatter.digitsOnly, LengthLimitingTextInputFormatter(6)],
                      decoration: const InputDecoration(labelText: 'Guest PIN', prefixIcon: Icon(Icons.pin_outlined), helperText: 'Ask your business owner for the guest PIN'),
                      onFieldSubmitted: (_) => _submit(),
                      validator: (v) => (v == null || v.length < 4) ? 'Enter the 4–6 digit PIN' : null,
                    ),
                  if (_error != null) ...[
                    const SizedBox(height: 16),
                    Container(
                      padding: const EdgeInsets.all(12),
                      decoration: BoxDecoration(color: theme.colorScheme.errorContainer, borderRadius: BorderRadius.circular(8)),
                      child: Text(_error!, style: TextStyle(color: theme.colorScheme.onErrorContainer)),
                    ),
                  ],
                  const SizedBox(height: 24),
                  FilledButton(
                    onPressed: _busy ? null : _submit,
                    style: FilledButton.styleFrom(minimumSize: const Size.fromHeight(52)),
                    child: _busy ? const SizedBox.square(dimension: 22, child: CircularProgressIndicator(strokeWidth: 2.5)) : const Text('Sign in'),
                  ),
                  const SizedBox(height: 16),
                  TextButton(
                    onPressed: () => showDialog<void>(
                      context: context,
                      builder: (c) => AlertDialog(
                        title: const Text('Forgot password?'),
                        content: const Text('Please ask your business owner or manager to reset your password from the Business Portal.'),
                        actions: [TextButton(onPressed: () => Navigator.pop(c), child: const Text('OK'))],
                      ),
                    ),
                    child: const Text('Forgot password?'),
                  ),
                ]),
              ),
            ),
          ),
        ),
      ),
    );
  }
}
