import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:matrimony_mobile/api.dart';
import 'package:matrimony_mobile/main.dart';
import 'package:matrimony_mobile/onboarding.dart';

void main() {
  testWidgets('Sign-in and registration routes are reachable', (tester) async {
    await tester.pumpWidget(const MatrimonyApp());
    expect(find.text('Email address'), findsOneWidget);
    expect(find.text('Password'), findsOneWidget);
    await tester.tap(find.text('Create an account'));
    await tester.pump();
    expect(find.text('Send SMS code'), findsOneWidget);
    expect(find.text('Password'), findsNothing);
  });

  testWidgets('SMS verification precedes password creation', (tester) async {
    final api = _RegistrationApi();
    addTearDown(api.dispose);
    var signedIn = false;
    await tester.pumpWidget(
      MaterialApp(
        home: AuthPage(
          api: api,
          name: 'Test Matrimony',
          onAuthenticated: () => signedIn = true,
        ),
      ),
    );
    await tester.tap(find.text('Create an account'));
    await tester.pump();
    await tester.enterText(
      find.widgetWithText(TextFormField, 'Name'),
      'Test Member',
    );
    await tester.enterText(
      find.widgetWithText(TextFormField, 'Email address'),
      'member@example.test',
    );
    await tester.enterText(
      find.widgetWithText(TextFormField, 'Mobile number'),
      '+919000000001',
    );
    await tester.tap(find.text('Send SMS code'));
    await tester.pumpAndSettle();
    expect(find.text('Password'), findsNothing);
    await tester.enterText(
      find.widgetWithText(TextFormField, 'SMS verification code'),
      '123456',
    );
    await tester.tap(find.text('Verify'));
    await tester.pumpAndSettle();
    expect(find.text('SMS verification code'), findsNothing);
    await tester.enterText(
      find.widgetWithText(TextFormField, 'Password'),
      'synthetic-password',
    );
    await tester.enterText(
      find.widgetWithText(TextFormField, 'Confirm password'),
      'synthetic-password',
    );
    await tester.tap(find.text('Create account'));
    await tester.pumpAndSettle();
    expect(signedIn, isTrue);
    expect(api.token, 'test-token');
  });

  testWidgets('Partner preferences load multi-select answers from the web', (
    tester,
  ) async {
    final api = _RegistrationApi();
    addTearDown(api.dispose);
    await tester.pumpWidget(
      MaterialApp(
        home: Scaffold(
          body: OnboardingStep(
            api: api,
            step: 7,
            profileCode: 'TN-MAT-12345678',
            onSaved: () {},
            initial: const {
              'preferred_city': ['Chennai', 'Madurai'],
              'preferred_diet': ['vegetarian', 'vegan'],
            },
          ),
        ),
      ),
    );
    expect(find.text('Profile ID TN-MAT-12345678'), findsOneWidget);
    expect(find.text('Chennai\nMadurai'), findsOneWidget);
    await tester.drag(find.byType(ListView), const Offset(0, -450));
    await tester.pumpAndSettle();
    expect(
      tester
          .widget<CheckboxListTile>(
            find.widgetWithText(CheckboxListTile, 'Vegan'),
          )
          .value,
      isTrue,
    );
  });

  test('Message retry keys are distinct UUID v4 values', () {
    final pattern = RegExp(
      r'^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$',
    );
    final key = randomRequestId();
    expect(key, matches(pattern));
    expect(key, isNot(randomRequestId()));
  });
}

class _RegistrationApi extends MatrimonyApi {
  @override
  Future<Map<String, dynamic>> call(
    String path, {
    String method = 'GET',
    Map<String, Object?>? data,
  }) async {
    expect(method, 'POST');
    switch (path) {
      case '/auth/register':
        expect(data, containsPair('name', 'Test Member'));
        expect(data, containsPair('mobile', '+919000000001'));
        return {'challenge_id': 'test-challenge'};
      case '/auth/check-sms':
        expect(data, {'challenge_id': 'test-challenge', 'sms_code': '123456'});
        return {'sms_proof': 'test-proof'};
      case '/auth/verify-otp':
        expect(data, {
          'challenge_id': 'test-challenge',
          'sms_proof': 'test-proof',
          'password': 'synthetic-password',
          'password_confirmation': 'synthetic-password',
        });
        return {'token': 'test-token'};
      default:
        fail('Unexpected registration request');
    }
  }
}
