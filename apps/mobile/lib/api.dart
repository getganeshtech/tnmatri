import 'dart:convert';
import 'dart:io';
import 'dart:math';

import 'package:flutter/foundation.dart';

class ApiFailure implements Exception {
  ApiFailure(this.message);
  final String message;
  @override
  String toString() => message;
}

class MatrimonyApi {
  static const origin = String.fromEnvironment(
    'MATRIMONY_API_URL',
    defaultValue: 'http://10.0.2.2:8000/api/v1',
  );
  static const brand = String.fromEnvironment(
    'MATRIMONY_BRAND',
    defaultValue: 'tamizhan',
  );
  final _client = HttpClient()..connectionTimeout = const Duration(seconds: 8);
  String? token;

  Future<Map<String, dynamic>> call(
    String path, {
    String method = 'GET',
    Map<String, Object?>? data,
  }) async {
    final uri = Uri.parse(origin.replaceFirst(RegExp(r'/$'), '') + path);
    if (uri.host.isEmpty || (!kDebugMode && uri.scheme != 'https')) {
      throw ApiFailure('Configure a secure API address for this app.');
    }
    try {
      final request = await _client.openUrl(method, uri);
      request.followRedirects = false;
      request.headers.set('Accept', 'application/json');
      request.headers.set('X-Matrimony-Brand', brand);
      if (token != null) request.headers.set('Authorization', 'Bearer $token');
      if (data != null) {
        request.headers.contentType = ContentType.json;
        request.write(jsonEncode(data));
      }
      final response = await request.close().timeout(
        const Duration(seconds: 12),
      );
      if (response.statusCode == 204) return {};
      final decoded = jsonDecode(await utf8.decoder.bind(response).join());
      if (decoded is! Map<String, dynamic>)
        throw ApiFailure('Invalid server response.');
      if (response.statusCode >= 200 && response.statusCode < 300)
        return decoded;
      if (response.statusCode >= 500)
        throw ApiFailure('The service is temporarily unavailable.');
      if (response.statusCode == 401)
        throw ApiFailure('Sign in again to continue.');
      final errors = decoded['errors'];
      if (errors is Map && errors.values.firstOrNull is List) {
        throw ApiFailure((errors.values.first as List).first.toString());
      }
      throw ApiFailure(
        decoded['message']?.toString() ?? 'The request could not be completed.',
      );
    } on ApiFailure {
      rethrow;
    } catch (_) {
      throw ApiFailure(
        'Could not connect. Check your connection and try again.',
      );
    }
  }

  void dispose() => _client.close(force: true);
}

String randomRequestId() {
  final random = Random.secure();
  final bytes = List.generate(16, (_) => random.nextInt(256));
  bytes[6] = (bytes[6] & 15) | 64;
  bytes[8] = (bytes[8] & 63) | 128;
  final hex = bytes
      .map((byte) => byte.toRadixString(16).padLeft(2, '0'))
      .join();
  return '${hex.substring(0, 8)}-${hex.substring(8, 12)}-${hex.substring(12, 16)}-${hex.substring(16, 20)}-${hex.substring(20)}';
}
