import 'package:flutter/material.dart';

import 'api.dart';
import 'member_home.dart';

void main() => runApp(const MatrimonyApp());

class MatrimonyApp extends StatefulWidget {
  const MatrimonyApp({super.key});

  @override
  State<MatrimonyApp> createState() => _MatrimonyAppState();
}

class _MatrimonyAppState extends State<MatrimonyApp> {
  final api = MatrimonyApi();

  @override
  void dispose() {
    api.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final name = MatrimonyApi.brand == 'tamizhan'
        ? 'Tamizhan Matrimony'
        : 'IndianMatrimony';
    return MaterialApp(
      title: name,
      theme: ThemeData(
        colorScheme: ColorScheme.fromSeed(seedColor: const Color(0xff800020)),
        scaffoldBackgroundColor: const Color(0xfffff8ee),
        inputDecorationTheme: const InputDecorationTheme(
          border: OutlineInputBorder(),
        ),
      ),
      home: api.token == null
          ? AuthPage(
              api: api,
              name: name,
              onAuthenticated: () => setState(() {}),
            )
          : MemberHome(
              api: api,
              name: name,
              onSignOut: () async {
                try {
                  await api.call('/auth/logout', method: 'POST');
                } on ApiFailure {
                  // Drop the local session if the server cannot be reached.
                }
                if (mounted) setState(() => api.token = null);
              },
            ),
    );
  }
}

enum AuthStep { login, register, verify, createPassword }

class AuthPage extends StatefulWidget {
  const AuthPage({
    super.key,
    required this.api,
    required this.name,
    required this.onAuthenticated,
  });
  final MatrimonyApi api;
  final String name;
  final VoidCallback onAuthenticated;

  @override
  State<AuthPage> createState() => _AuthPageState();
}

class _AuthPageState extends State<AuthPage> {
  final email = TextEditingController();
  final name = TextEditingController();
  final mobile = TextEditingController();
  final password = TextEditingController();
  final confirmation = TextEditingController();
  final code = TextEditingController();
  final form = GlobalKey<FormState>();
  AuthStep step = AuthStep.login;
  String? challenge;
  String? smsProof;
  String? notice;
  bool busy = false;

  @override
  void dispose() {
    email.dispose();
    name.dispose();
    mobile.dispose();
    password.dispose();
    confirmation.dispose();
    code.dispose();
    super.dispose();
  }

  Future<void> submit() async {
    if (busy || !form.currentState!.validate()) return;
    setState(() {
      busy = true;
      notice = null;
    });
    try {
      final response = switch (step) {
        AuthStep.login => await widget.api.call(
          '/auth/login',
          method: 'POST',
          data: {'email': email.text.trim(), 'password': password.text},
        ),
        AuthStep.register => await widget.api.call(
          '/auth/register',
          method: 'POST',
          data: {
            'name': name.text.trim(),
            'email': email.text.trim(),
            'mobile': mobile.text.trim(),
          },
        ),
        AuthStep.verify => await widget.api.call(
          '/auth/check-sms',
          method: 'POST',
          data: {'challenge_id': challenge, 'sms_code': code.text.trim()},
        ),
        AuthStep.createPassword => await widget.api.call(
          '/auth/verify-otp',
          method: 'POST',
          data: {
            'challenge_id': challenge,
            'sms_proof': smsProof,
            'password': password.text,
            'password_confirmation': confirmation.text,
          },
        ),
      };
      if (!mounted) return;
      if (step == AuthStep.register) {
        setState(() {
          challenge = response['challenge_id'] as String;
          step = AuthStep.verify;
        });
      } else if (step == AuthStep.verify) {
        setState(() {
          smsProof = response['sms_proof'] as String;
          code.clear();
          step = AuthStep.createPassword;
        });
      } else {
        widget.api.token = response['token'] as String;
        widget.onAuthenticated();
      }
    } on ApiFailure catch (error) {
      if (mounted) setState(() => notice = error.message);
    } finally {
      if (mounted) setState(() => busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final title = switch (step) {
      AuthStep.login => 'Sign in',
      AuthStep.register => 'Create an account',
      AuthStep.verify => 'Verify your mobile number',
      AuthStep.createPassword => 'Choose a password',
    };
    final button = switch (step) {
      AuthStep.login => 'Sign in',
      AuthStep.register => 'Send SMS code',
      AuthStep.verify => 'Verify',
      AuthStep.createPassword => 'Create account',
    };
    return Scaffold(
      appBar: AppBar(title: Text(widget.name)),
      body: Form(
        key: form,
        child: ListView(
          padding: const EdgeInsets.all(24),
          children: [
            Text(title, style: Theme.of(context).textTheme.headlineMedium),
            const SizedBox(height: 20),
            if (step == AuthStep.register) field(name, 'Name', limit: 50),
            if (step == AuthStep.login || step == AuthStep.register)
              field(
                email,
                'Email address',
                keyboard: TextInputType.emailAddress,
                limit: 190,
              ),
            if (step == AuthStep.register)
              field(
                mobile,
                'Mobile number',
                keyboard: TextInputType.phone,
                limit: 24,
              ),
            if (step == AuthStep.verify) ...[
              const Text(
                'Enter the six-digit code sent to your mobile number.',
              ),
              const SizedBox(height: 12),
              field(
                code,
                'SMS verification code',
                keyboard: TextInputType.number,
                limit: 6,
                validate: (value) => RegExp(r'^\d{6}$').hasMatch(value)
                    ? null
                    : 'Enter a six-digit code',
              ),
            ],
            if (step == AuthStep.login || step == AuthStep.createPassword)
              field(
                password,
                'Password',
                secret: true,
                limit: 72,
                validate: step == AuthStep.createPassword
                    ? (value) => value.length < 12
                          ? 'Use at least 12 characters'
                          : null
                    : null,
              ),
            if (step == AuthStep.createPassword)
              field(
                confirmation,
                'Confirm password',
                secret: true,
                limit: 72,
                validate: (value) =>
                    value == password.text ? null : 'Passwords must match',
              ),
            if (notice != null)
              Text(
                notice!,
                style: TextStyle(color: Theme.of(context).colorScheme.error),
              ),
            FilledButton(
              onPressed: busy ? null : submit,
              child: Text(busy ? 'Please wait…' : button),
            ),
            if (step == AuthStep.verify || step == AuthStep.createPassword)
              TextButton(
                onPressed: busy
                    ? null
                    : () => setState(() => resetTo(AuthStep.register)),
                child: const Text('Request a new code'),
              ),
            TextButton(
              onPressed: busy
                  ? null
                  : () => setState(() {
                      resetTo(
                        step == AuthStep.login
                            ? AuthStep.register
                            : AuthStep.login,
                      );
                    }),
              child: Text(
                step == AuthStep.login
                    ? 'Create an account'
                    : 'Back to sign in',
              ),
            ),
          ],
        ),
      ),
    );
  }

  void resetTo(AuthStep destination) {
    step = destination;
    notice = null;
    challenge = null;
    smsProof = null;
    password.clear();
    confirmation.clear();
    code.clear();
  }

  Widget field(
    TextEditingController controller,
    String label, {
    bool secret = false,
    TextInputType? keyboard,
    required int limit,
    String? Function(String)? validate,
  }) {
    return Padding(
      padding: const EdgeInsets.only(bottom: 16),
      child: TextFormField(
        controller: controller,
        decoration: InputDecoration(labelText: label, counterText: ''),
        keyboardType: keyboard,
        obscureText: secret,
        maxLength: limit,
        validator: (value) => value == null || value.trim().isEmpty
            ? 'Required'
            : validate?.call(value),
      ),
    );
  }
}
