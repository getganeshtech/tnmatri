<?php

namespace App\Modules\Search;

use App\Models\User;
use App\Modules\Matchmaking\BirthOptions;
use App\Modules\Profile\Profile;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class ProfileDiscovery
{
    public function publicProfiles(int $brandId, ?User $viewer = null): Builder
    {
        if ($viewer?->brand_id === $brandId) {
            return $this->visibleTo($viewer);
        }

        return Profile::query()->where('profiles.brand_id', $brandId)
            ->where('profiles.status', 'approved')->where('profiles.discoverable', true);
    }

    public function visibleTo(User $viewer): Builder
    {
        return $this->browseFor($this->peers($viewer), $viewer)->where('profiles.discoverable', true);
    }

    public function browseFor(Builder $query, User $viewer): Builder
    {
        $target = match ($viewer->profile?->gender) {
            'man' => 'woman',
            'woman' => 'man',
            default => null,
        };

        return $target === null ? $query : $query->where('profiles.gender', $target);
    }

    public function peers(User $viewer): Builder
    {
        return Profile::query()->where('profiles.brand_id', $viewer->brand_id)->where('profiles.status', 'approved')
            ->with(['previewPhoto', 'user'])
            ->where('profiles.user_id', '!=', $viewer->id)
            ->whereNotIn('profiles.user_id', DB::table('blocked_users')->where('blocker_id', $viewer->id)->select('blocked_id'))
            ->whereNotIn('profiles.user_id', DB::table('blocked_users')->where('blocked_id', $viewer->id)->select('blocker_id'));
    }

    public function card(Profile $profile): array
    {
        return [
            'id' => $profile->public_id,
            'profile_code' => $profile->profile_code,
            'name' => $profile->display_name,
            'age' => $profile->date_of_birth?->age,
            'city' => $profile->city,
            'marriage_status' => $profile->marriage_status,
            'education' => $profile->education,
            'occupation' => $profile->occupation,
        ] + ($profile->previewPhoto ? ['photo' => $profile->previewPhoto->public_id] : []) + [
            'online' => $profile->user?->last_active_at?->gt(now()->subMinutes(5)) ?? false,
        ];
    }

    public function preview(int $brandId, ?string $city = null, ?User $viewer = null): array
    {
        $query = $this->publicProfiles($brandId, $viewer)->with(['previewPhoto', 'user']);
        if (filled($city)) {
            $query->whereRaw('LOWER(TRIM(profiles.city)) = ?', [mb_strtolower(trim($city))]);
        }
        $profiles = $query->orderBy('profiles.id')->get()
            ->map(fn (Profile $profile): array => [
                'id' => $profile->public_id,
                'profile_code' => $profile->profile_code,
                'gender' => $profile->gender,
                'name' => $profile->display_name,
                'age' => $profile->date_of_birth?->age,
                'education' => $profile->education,
                'occupation' => $profile->occupation,
                'language' => $profile->answers[2]['mother_tongue'] ?? null,
                'city' => $profile->city,
                'photo' => $profile->previewPhoto?->public_id,
                'online' => $profile->user?->last_active_at?->gt(now()->subMinutes(5)) ?? false,
            ]);

        return [
            'men' => $profiles->filter(fn (array $card) => $card['gender'] === 'man')->values(),
            'women' => $profiles->filter(fn (array $card) => $card['gender'] === 'woman')->values(),
        ];
    }

    public function full(Profile $profile): array
    {
        $answers = $profile->answers ?? [];
        $card = $this->card($profile);
        $clean = function (string|array|null $value): ?string {
            $value = is_array($value) ? implode(', ', array_filter($value, 'is_string')) : $value;

            return filled($value) ? $value : null;
        };

        return $card + [
            'detail' => [
                'personal' => [
                    'name' => $profile->display_name,
                    'date_of_birth' => $profile->date_of_birth?->format('d M Y'),
                    'gender' => $clean($profile->gender),
                    'marriage_status' => $clean($profile->marriage_status),
                    'mother_tongue' => $clean($answers[2]['mother_tongue'] ?? null),
                    'religion' => $clean($answers[2]['religion'] ?? null),
                    'community' => $clean($answers[2]['community'] ?? null),
                ],
                'career' => [
                    'city' => $clean($profile->city),
                    'education' => $clean($profile->education),
                    'occupation' => $clean($profile->occupation),
                    'diet' => $clean($answers[4]['diet'] ?? null),
                ],
                'family' => [
                    'father_name' => $clean($answers[4]['father_name'] ?? null),
                    'mother_name' => $clean($answers[4]['mother_name'] ?? null),
                    'brothers' => $clean($answers[4]['brothers'] ?? null),
                    'sisters' => $clean($answers[4]['sisters'] ?? null),
                    'background' => $clean($answers[4]['family_summary'] ?? null),
                    'lifestyle' => $clean($answers[4]['lifestyle_summary'] ?? null),
                    'interests' => $clean($answers[4]['interests'] ?? null),
                ],
                'birth' => [
                    'birth_time' => $clean($answers[5]['birth_time'] ?? null),
                    'birth_city' => $clean($answers[5]['birth_city'] ?? null),
                    'rasi' => BirthOptions::RASIS[$answers[5]['rasi'] ?? -1] ?? null,
                    'nakshatra' => BirthOptions::STARS[$answers[5]['nakshatra'] ?? -1] ?? null,
                    'padham' => BirthOptions::PADAMS[$answers[5]['nakshatra_pada'] ?? 0] ?? null,
                ],
            ],
        ];
    }
}
