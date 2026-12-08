import 'dart:async';

import 'package:flutter/material.dart';

import 'api.dart';

class ThreadPage extends StatefulWidget {
  const ThreadPage({super.key, required this.api, required this.id});
  final MatrimonyApi api;
  final String id;

  @override
  State<ThreadPage> createState() => _ThreadPageState();
}

class _ThreadPageState extends State<ThreadPage> {
  final composer = TextEditingController();
  final scroll = ScrollController();
  late final Timer timer;
  Map<String, dynamic>? data;
  String? notice;
  String? attemptedText;
  String? requestId;
  int readThrough = 0;
  bool loading = false;
  bool sending = false;

  String get endpoint => '/conversations/${widget.id}';

  @override
  void initState() {
    super.initState();
    refresh();
    timer = Timer.periodic(const Duration(seconds: 4), (_) {
      if (WidgetsBinding.instance.lifecycleState == AppLifecycleState.resumed)
        refresh();
    });
  }

  @override
  void dispose() {
    timer.cancel();
    composer.dispose();
    scroll.dispose();
    super.dispose();
  }

  Future<void> refresh() async {
    if (loading || !mounted) return;
    loading = true;
    try {
      final response = await widget.api.call('$endpoint/messages');
      if (!mounted) return;
      setState(() {
        data = response;
        notice = null;
      });
      final messages = response['messages'] as List;
      final latest = messages.isEmpty ? null : messages.last['id'] as int;
      if (latest != null && latest > readThrough) {
        WidgetsBinding.instance.addPostFrameCallback((_) {
          if (mounted && scroll.hasClients)
            scroll.jumpTo(scroll.position.maxScrollExtent);
        });
        await widget.api.call(
          '$endpoint/read',
          method: 'POST',
          data: {'through': latest},
        );
        readThrough = latest;
      }
    } on ApiFailure catch (error) {
      if (mounted)
        setState(() {
          data = null;
          notice = error.message;
        });
    } finally {
      loading = false;
    }
  }

  Future<void> send() async {
    final text = composer.text.trim();
    if (sending || text.isEmpty) return;
    if (attemptedText != text) {
      attemptedText = text;
      requestId = randomRequestId();
    }
    setState(() => sending = true);
    try {
      await widget.api.call(
        '$endpoint/messages',
        method: 'POST',
        data: {'client_id': requestId, 'body': text},
      );
      if (!mounted) return;
      composer.clear();
      requestId = null;
      attemptedText = null;
      await refresh();
    } on ApiFailure catch (error) {
      if (mounted)
        ScaffoldMessenger.of(
          context,
        ).showSnackBar(SnackBar(content: Text(error.message)));
    } finally {
      if (mounted) setState(() => sending = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final conversation = data;
    return Scaffold(
      appBar: AppBar(
        title: Text(
          conversation?['profile']?['name']?.toString() ?? 'Conversation',
        ),
      ),
      body: conversation == null
          ? Center(
              child: notice == null
                  ? const CircularProgressIndicator()
                  : Text(notice!),
            )
          : SafeArea(
              child: Column(
                children: [
                  Expanded(
                    child: ListView(
                      controller: scroll,
                      padding: const EdgeInsets.all(12),
                      children: [
                        for (final message in conversation['messages'] as List)
                          Align(
                            alignment: message['mine'] == true
                                ? Alignment.centerRight
                                : Alignment.centerLeft,
                            child: Card(
                              child: Padding(
                                padding: const EdgeInsets.all(10),
                                child: Text(message['body'].toString()),
                              ),
                            ),
                          ),
                      ],
                    ),
                  ),
                  Padding(
                    padding: const EdgeInsets.all(12),
                    child: Row(
                      children: [
                        Expanded(
                          child: TextField(
                            controller: composer,
                            enabled: !sending,
                            maxLength: 2000,
                            decoration: const InputDecoration(
                              labelText: 'Message',
                              counterText: '',
                            ),
                          ),
                        ),
                        IconButton(
                          onPressed: sending ? null : send,
                          tooltip: 'Send message',
                          icon: const Icon(Icons.send),
                        ),
                      ],
                    ),
                  ),
                ],
              ),
            ),
    );
  }
}
