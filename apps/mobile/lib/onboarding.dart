import 'package:flutter/material.dart';

import 'api.dart';

class OnboardingStep extends StatefulWidget {
  const OnboardingStep({
    super.key,
    required this.api,
    required this.step,
    required this.initial,
    required this.onSaved,
    this.profileCode,
  });
  final MatrimonyApi api;
  final int step;
  final Map<String, dynamic> initial;
  final VoidCallback onSaved;
  final String? profileCode;

  @override
  State<OnboardingStep> createState() => _OnboardingStepState();
}

class _OnboardingStepState extends State<OnboardingStep> {
  late final Map<String, Object?> answers = Map.of(widget.initial)
    ..remove('preferred_gender');
  String? notice;
  bool busy = false;
  static const titles = [
    'Personal details',
    'Language and community',
    'Location and career',
    'Family and lifestyle',
    'Birth details',
    'Profile visibility',
    'Partner preferences',
    'Review and submit',
  ];
  static const genders = {
    'woman': 'Woman',
    'man': 'Man',
    'nonbinary': 'Non-binary',
  };
  static const diets = {
    'vegetarian': 'Vegetarian',
    'vegan': 'Vegan',
    'nonvegetarian': 'Non-vegetarian',
  };

  Future<void> save() async {
    if (busy) return;
    setState(() {
      busy = true;
      notice = null;
    });
    try {
      await widget.api.call(
        '/profile/me',
        method: 'PATCH',
        data: {
          ...answers,
          'step': widget.step,
          if (widget.step == 6) 'discoverable': answers['discoverable'] == true,
          if (widget.step == 8) 'consent': answers['consent'] == true,
        },
      );
      if (mounted) widget.onSaved();
    } on ApiFailure catch (error) {
      if (mounted) setState(() => notice = error.message);
    } finally {
      if (mounted) setState(() => busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final fields = switch (widget.step) {
      1 => [
        field('display_name', 'Preferred name'),
        field('date_of_birth', 'Date of birth (YYYY-MM-DD)'),
        options('gender', 'Gender', {
          ...genders,
          'undisclosed': 'Prefer not to say',
        }),
      ],
      2 => [
        field('mother_tongue', 'Mother tongue'),
        field('religion', 'Religion'),
        field('community', 'Community'),
      ],
      3 => [
        field('city', 'City'),
        field('education', 'Education'),
        field('occupation', 'Occupation'),
      ],
      4 => [
        field('family_summary', 'Family background'),
        field('lifestyle_summary', 'Lifestyle'),
        options('diet', 'Diet', diets),
        field('interests', 'Interests (comma separated)'),
      ],
      5 => [
        field('birth_time', 'Birth time (HH:MM)'),
        field('birth_city', 'City of birth'),
      ],
      6 => [
        CheckboxListTile(
          value: answers['discoverable'] == true,
          onChanged: (value) => setState(() => answers['discoverable'] = value),
          title: const Text('Show my approved profile to approved members'),
        ),
      ],
      7 => [
        field('age_min', 'Minimum preferred age'),
        field('age_max', 'Maximum preferred age'),
        preferenceList('preferred_city', 'Preferred cities'),
        preferenceList('preferred_education', 'Preferred education'),
        preferenceList('preferred_occupation', 'Preferred occupations'),
        preferenceList('preferred_language', 'Preferred languages'),
        const Text('Preferred diet'),
        for (final diet in diets.entries)
          CheckboxListTile(
            title: Text(diet.value),
            contentPadding: EdgeInsets.zero,
            value: preferenceValues('preferred_diet').contains(diet.key),
            onChanged: (checked) {
              final selected = preferenceValues('preferred_diet').toSet();
              if (checked == true) {
                selected.add(diet.key);
              } else {
                selected.remove(diet.key);
              }
              setState(() => answers['preferred_diet'] = selected.toList());
            },
          ),
      ],
      _ => [
        CheckboxListTile(
          value: answers['consent'] == true,
          onChanged: (value) => setState(() => answers['consent'] = value),
          title: const Text(
            'This is my profile. I agree to submit it for moderation.',
          ),
        ),
      ],
    };
    return ListView(
      padding: const EdgeInsets.all(24),
      children: [
        Text('Step ${widget.step} of 8'),
        Text(
          titles[widget.step - 1],
          style: Theme.of(context).textTheme.headlineMedium,
        ),
        if (widget.profileCode case final String code) Text('Profile ID $code'),
        const SizedBox(height: 16),
        ...fields,
        if (notice != null)
          Text(
            notice!,
            style: TextStyle(color: Theme.of(context).colorScheme.error),
          ),
        FilledButton(
          onPressed: busy ? null : save,
          child: Text(
            widget.step == 8 ? 'Submit for review' : 'Save and continue',
          ),
        ),
      ],
    );
  }

  Widget field(String name, String label) => Padding(
    padding: const EdgeInsets.only(bottom: 12),
    child: TextFormField(
      initialValue: answers[name]?.toString(),
      decoration: InputDecoration(labelText: label),
      onChanged: (value) =>
          answers[name] = value.trim().isEmpty ? null : value.trim(),
    ),
  );

  List<String> preferenceValues(String name) => switch (answers[name]) {
    final List values => values.whereType<String>().toList(),
    final String value when value.isNotEmpty => [value],
    _ => [],
  };

  Widget preferenceList(String name, String label) => Padding(
    padding: const EdgeInsets.only(bottom: 12),
    child: TextFormField(
      initialValue: preferenceValues(name).join('\n'),
      decoration: InputDecoration(
        labelText: label,
        helperText: 'One option per line',
      ),
      keyboardType: TextInputType.multiline,
      maxLines: 3,
      minLines: 1,
      onChanged: (value) => answers[name] = value
          .split('\n')
          .map((option) => option.trim())
          .where((option) => option.isNotEmpty)
          .toSet()
          .toList(),
    ),
  );

  Widget options(String name, String label, Map<String, String> entries) =>
      Padding(
        padding: const EdgeInsets.only(bottom: 12),
        child: DropdownButtonFormField<String>(
          initialValue: answers[name]?.toString() ?? '',
          decoration: InputDecoration(labelText: label),
          items: ['', ...entries.keys]
              .map(
                (value) => DropdownMenuItem(
                  value: value,
                  child: Text(entries[value] ?? 'Choose if applicable'),
                ),
              )
              .toList(),
          onChanged: (value) => answers[name] = value == '' ? null : value,
        ),
      );
}
