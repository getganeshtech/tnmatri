<?php

namespace App\Modules\Matchmaking;

use App\Modules\Profile\Profile;

class PreferenceScore
{
    private const WEIGHTS = [
        'Mutual preferences' => 30,
        'Preferred age range' => 15,
        'Preferred city' => 15,
        'Education and career preferences' => 15,
        'Lifestyle preference' => 10,
        'Language preference' => 10,
        'Shared interests' => 5,
    ];

    public function eligibleForPlacement(Profile $viewer, Profile $candidate): bool
    {
        if (! $this->allowsGenderPair($viewer, $candidate)) {
            return false;
        }

        $factors = array_merge(array_values($this->preferences($viewer, $candidate)), array_values($this->preferences($candidate, $viewer)));

        return ! in_array(false, $factors, true) && ! in_array(null, $factors, true);
    }

    public function targetGender(Profile $viewer): ?string
    {
        return match ($viewer->gender) {
            'man' => 'woman',
            'woman' => 'man',
            default => null,
        };
    }

    private function allowsGenderPair(Profile $viewer, Profile $candidate): bool
    {
        $viewerPreference = $this->targetGender($viewer);
        $candidatePreference = $this->targetGender($candidate);

        return ($viewerPreference === null || $viewerPreference === $candidate->gender)
            && ($candidatePreference === null || $candidatePreference === $viewer->gender);
    }

    public function compare(Profile $viewer, Profile $candidate): array
    {
        $forward = $this->preferences($viewer, $candidate);
        $reverse = $this->preferences($candidate, $viewer);
        $forwardAverage = $this->average($forward);
        $reverseAverage = $this->average($reverse);
        $mutual = $this->allowsGenderPair($viewer, $candidate) && $forwardAverage === 1.0 && $reverseAverage === 1.0
            && ! in_array(null, $forward, true) && ! in_array(null, $reverse, true);
        $viewerTopics = $this->topics($viewer->answers[4]['interests'] ?? '');
        $candidateTopics = $this->topics($candidate->answers[4]['interests'] ?? '');

        $factors = [
            'Mutual preferences' => $forwardAverage !== null && $reverseAverage !== null ? ($forwardAverage + $reverseAverage) / 2 : null,
            'Preferred age range' => $forward['age'] ?? null,
            'Preferred city' => $forward['city'] ?? null,
            'Education and career preferences' => $this->average(array_intersect_key($forward, ['education' => true, 'occupation' => true])),
            'Lifestyle preference' => $forward['diet'] ?? null,
            'Language preference' => $forward['language'] ?? null,
            'Shared interests' => $viewerTopics && $candidateTopics
                ? count(array_intersect($viewerTopics, $candidateTopics)) / count(array_unique([...$viewerTopics, ...$candidateTopics]))
                : null,
        ];
        $coverage = 0;
        $points = 0;
        $reasons = [];
        foreach ($factors as $label => $value) {
            if ($value === null) {
                continue;
            }
            $coverage += self::WEIGHTS[$label];
            $points += $value * self::WEIGHTS[$label];
            if ($value === 1 || $value === 1.0) {
                $reasons[] = $label;
            }
        }

        return [
            'score' => $coverage ? (int) round($points * 100 / $coverage) : null,
            'coverage' => $coverage,
            'mutual' => $mutual,
            'reasons' => $reasons,
        ];
    }

    private function preferences(Profile $source, Profile $target): array
    {
        $preferences = $source->answers[7] ?? [];
        $checks = [];
        $fields = [
            'city' => $target->city,
            'education' => $target->education,
            'occupation' => $target->occupation,
            'diet' => $target->answers[4]['diet'] ?? null,
            'language' => $target->answers[2]['mother_tongue'] ?? null,
        ];
        foreach ($fields as $field => $actual) {
            $requested = array_filter((array) ($preferences['preferred_'.$field] ?? []), fn (string $value) => filled($value));
            if ($requested) {
                $options = array_map($this->normalize(...), $requested);
                $checks[$field] = filled($actual) ? in_array($this->normalize($actual), $options, true) : null;
            }
        }
        if (isset($preferences['age_min'], $preferences['age_max'])) {
            $age = $target->date_of_birth?->age;
            $checks['age'] = $age === null ? null : $age >= $preferences['age_min'] && $age <= $preferences['age_max'];
        }

        return $checks;
    }

    private function average(array $checks): ?float
    {
        $checks = array_filter($checks, fn (?bool $check) => $check !== null);

        return $checks ? count(array_filter($checks)) / count($checks) : null;
    }

    private function topics(string|array $value): array
    {
        $topics = is_array($value) ? array_filter($value, 'is_string') : explode(',', $value);

        return array_values(array_unique(array_filter(array_map($this->normalize(...), $topics))));
    }

    private function normalize(string $value): string
    {
        return mb_strtolower(trim($value));
    }
}
