import 'package:flutter/material.dart';

import 'api.dart';
import 'onboarding.dart';
import 'thread.dart';

class MemberHome extends StatefulWidget {
  const MemberHome({
    super.key,
    required this.api,
    required this.name,
    required this.onSignOut,
  });
  final MatrimonyApi api;
  final String name;
  final Future<void> Function() onSignOut;

  @override
  State<MemberHome> createState() => _MemberHomeState();
}

class _MemberHomeState extends State<MemberHome> {
  final city = TextEditingController();
  int tab = 0;
  late Future<Map<String, dynamic>> data = fetch();
  bool editing = false;

  Future<Map<String, dynamic>> fetch() => widget.api.call(switch (tab) {
    1 => '/profiles/search?city=${Uri.encodeQueryComponent(city.text.trim())}',
    2 => '/matches/daily',
    3 => '/interests',
    4 => '/conversations',
    _ => '/profile/me',
  });

  Future<void> refresh() async {
    final request = fetch();
    setState(() => data = request);
    try {
      await request;
    } on ApiFailure {
      // The page displays the same request's error.
    }
  }

  Future<void> runAction(
    String path, {
    String method = 'POST',
    Map<String, Object?>? data,
    String? success,
  }) async {
    try {
      await widget.api.call(path, method: method, data: data);
      if (!mounted) return;
      if (success != null)
        ScaffoldMessenger.of(
          context,
        ).showSnackBar(SnackBar(content: Text(success)));
      await refresh();
    } on ApiFailure catch (error) {
      if (mounted)
        ScaffoldMessenger.of(
          context,
        ).showSnackBar(SnackBar(content: Text(error.message)));
    }
  }

  @override
  void dispose() {
    city.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: Text(widget.name),
        actions: [
          IconButton(
            onPressed: widget.onSignOut,
            tooltip: 'Sign out',
            icon: const Icon(Icons.logout),
          ),
        ],
      ),
      bottomNavigationBar: NavigationBar(
        selectedIndex: tab,
        onDestinationSelected: (index) => setState(() {
          tab = index;
          editing = false;
          data = fetch();
        }),
        destinations: const [
          NavigationDestination(
            icon: Icon(Icons.person_outline),
            label: 'Profile',
          ),
          NavigationDestination(icon: Icon(Icons.search), label: 'Discover'),
          NavigationDestination(
            icon: Icon(Icons.auto_awesome_outlined),
            label: 'Matches',
          ),
          NavigationDestination(
            icon: Icon(Icons.favorite_border),
            label: 'Interests',
          ),
          NavigationDestination(
            icon: Icon(Icons.chat_bubble_outline),
            label: 'Chat',
          ),
        ],
      ),
      body: FutureBuilder(
        future: data,
        builder: (context, snapshot) {
          if (snapshot.connectionState == ConnectionState.waiting)
            return const Center(child: CircularProgressIndicator());
          if (snapshot.hasError)
            return Center(
              child: Padding(
                padding: const EdgeInsets.all(24),
                child: Column(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    Text(snapshot.error.toString()),
                    TextButton(
                      onPressed: refresh,
                      child: const Text('Refresh'),
                    ),
                  ],
                ),
              ),
            );
          final result = snapshot.data!;
          if (tab == 0) return profile(result);
          final rows = (result['data'] as List).cast<Map<String, dynamic>>();
          final featured = ((result['featured'] ?? []) as List)
              .cast<Map<String, dynamic>>();
          return RefreshIndicator(
            onRefresh: refresh,
            child: ListView(
              physics: const AlwaysScrollableScrollPhysics(),
              padding: const EdgeInsets.all(16),
              children: [
                if (tab == 1) ...[
                  TextField(
                    controller: city,
                    decoration: const InputDecoration(labelText: 'City'),
                    onSubmitted: (_) => refresh(),
                  ),
                  FilledButton(
                    onPressed: refresh,
                    child: const Text('Search profiles'),
                  ),
                  for (final candidate in featured)
                    profileCard(candidate, 'Featured · Paid placement'),
                ],
                if (rows.isEmpty)
                  const Padding(
                    padding: EdgeInsets.all(12),
                    child: Text('No results yet.'),
                  ),
                for (final row in rows)
                  if (tab == 3)
                    interestCard(row)
                  else if (tab == 4)
                    ListTile(
                      title: Text(row['profile']['name'].toString()),
                      subtitle: Text('${row['unread']} unread'),
                      onTap: () => openThread(row['id'].toString()),
                    )
                  else if (tab == 2)
                    profileCard(
                      row['profile'] as Map<String, dynamic>,
                      '${row['match']['score']}% preference fit',
                    )
                  else if (!featured.any((entry) => entry['id'] == row['id']))
                    profileCard(row, null),
              ],
            ),
          );
        },
      ),
    );
  }

  Widget profile(Map<String, dynamic> result) {
    final status = result['status'];
    final profileCode = result['profile_code'] as String?;
    if (status == 'deactivated' || status == 'suspended') {
      return ListView(
        padding: const EdgeInsets.all(24),
        children: [
          Text(
            status == 'suspended' ? 'Profile suspended' : 'Profile deactivated',
            style: Theme.of(context).textTheme.headlineMedium,
          ),
          if (profileCode != null) Text('Profile ID $profileCode'),
          if (status == 'deactivated')
            FilledButton(
              onPressed: () =>
                  runAction('/profile/me/resume', success: 'Profile resumed.'),
              child: const Text('Resume my profile'),
            )
          else
            const Text(
              'Contact support from the member website to ask for a review.',
            ),
        ],
      );
    }
    if (status == 'pending' || status == 'approved') {
      return ListView(
        padding: const EdgeInsets.all(24),
        children: [
          Text(
            status == 'pending' ? 'Profile submitted' : 'Profile approved',
            style: Theme.of(context).textTheme.headlineMedium,
          ),
          if (profileCode != null) Text('Profile ID $profileCode'),
          Text(
            status == 'pending'
                ? 'Your profile is awaiting review.'
                : 'Discover profiles and manage your connections.',
          ),
          const SizedBox(height: 16),
          if (status == 'approved')
            SwitchListTile(
              title: const Text('Share email with accepted connections'),
              value: result['contact_sharing'] == true,
              onChanged: (value) => runAction(
                '/profile/me/contact-sharing',
                method: 'PATCH',
                data: {'share_email': value},
              ),
            ),
          TextButton(onPressed: refresh, child: const Text('Refresh profile')),
        ],
      );
    }
    final step = status == 'rejected' && !editing
        ? 1
        : result['next_step'] as int;
    return OnboardingStep(
      key: ValueKey(step),
      api: widget.api,
      profileCode: profileCode,
      step: step,
      initial:
          ((result['answers'] as Map)[step.toString()] ?? {})
              as Map<String, dynamic>,
      onSaved: () {
        editing = true;
        refresh();
      },
    );
  }

  Widget profileCard(Map<String, dynamic> candidate, String? note) {
    return Card(
      child: Padding(
        padding: const EdgeInsets.all(12),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            if (note != null) Text(note),
            Text(
              '${candidate['name']}, ${candidate['age']}',
              style: Theme.of(context).textTheme.titleMedium,
            ),
            Text(candidate['city'].toString()),
            if (candidate['profile_code'] case final String code)
              Text('Profile ID $code'),
            Wrap(
              spacing: 8,
              children: [
                TextButton(
                  onPressed: () => runAction(
                    '/interests',
                    data: {'profile_id': candidate['id']},
                    success: 'Interest sent.',
                  ),
                  child: const Text('Send interest'),
                ),
                TextButton(
                  onPressed: () => runAction(
                    '/shortlists',
                    data: {'profile_id': candidate['id']},
                    success: 'Profile saved.',
                  ),
                  child: const Text('Shortlist'),
                ),
                TextButton(
                  onPressed: () => runAction(
                    '/profiles/${candidate['id']}/block',
                    success: 'Profile blocked.',
                  ),
                  child: const Text('Block'),
                ),
              ],
            ),
          ],
        ),
      ),
    );
  }

  Widget interestCard(Map<String, dynamic> row) {
    final sent = row['direction'] == 'sent';
    final pending = row['status'] == 'pending';
    return Card(
      child: ListTile(
        title: Text(row['profile']['name'].toString()),
        subtitle: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text('${row['direction']} · ${row['status']}'),
            if (row['conversation'] != null)
              TextButton(
                onPressed: () => openThread(row['conversation'].toString()),
                child: const Text('Open chat'),
              ),
            if (pending)
              Wrap(
                children: [
                  for (final decision
                      in sent ? ['withdrawn'] : ['accepted', 'declined'])
                    TextButton(
                      onPressed: () => runAction(
                        '/interests/${row['id']}',
                        method: 'PATCH',
                        data: {'decision': decision},
                      ),
                      child: Text(switch (decision) {
                        'withdrawn' => 'Withdraw',
                        'accepted' => 'Accept',
                        _ => 'Decline',
                      }),
                    ),
                ],
              ),
          ],
        ),
      ),
    );
  }

  Future<void> openThread(String id) async {
    await Navigator.of(context).push(
      MaterialPageRoute<void>(
        builder: (_) => ThreadPage(api: widget.api, id: id),
      ),
    );
    if (mounted) await refresh();
  }
}
