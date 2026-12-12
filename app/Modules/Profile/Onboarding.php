<?php

namespace App\Modules\Profile;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class Onboarding
{
    public const REVIEW_STEP = 8;

    public function show(Request $request): JsonResponse
    {
        $user = $request->user();

        return $this->response($user, $user->profile);
    }

    public function update(Request $request): JsonResponse
    {
        $step = (int) $request->validate(['step' => ['required', 'integer', 'between:1,'.self::REVIEW_STEP]])['step'];
        $answers = $request->validate($this->rules($step, $request));
        if ($step === 4) {
            foreach (['family_summary', 'lifestyle_summary', 'interests'] as $field) {
                if (is_array($answers[$field] ?? null)) {
                    $answers[$field] = implode(', ', $answers[$field]);
                }
            }
        }
        $user = $request->user();

        $profile = DB::transaction(function () use ($user, $step, $answers) {
            User::query()->lockForUpdate()->findOrFail($user->id);
            $profile = $user->profile()->firstOrNew([], [
                'brand_id' => $user->brand_id,
                'public_id' => Str::ulid()->toString(),
            ]);
            if ($profile->status === 'approved' && $step <= 5) {
                $saved = $profile->answers ?? [];
                $saved[$step] = array_replace($saved[$step] ?? [], $answers);
                $columns = match ($step) {
                    1 => array_intersect_key($answers, array_flip(['display_name', 'date_of_birth', 'gender'])),
                    3 => array_intersect_key($answers, array_flip(['city', 'marriage_status', 'education', 'occupation'])),
                    default => [],
                };
                $profile->fill($columns + ['answers' => $saved, 'status' => 'pending', 'submitted_at' => now()]);
                $profile->reviewed_at = null;
                $profile->save();
                $mail = app(\App\Modules\Notification\SiteEmails::class);
                $mail->staff($user->brand_id, ['brand_admin', 'moderator'], 'Profile edits ready for review', 'A member edited their profile. Review the updated details before approving it again.', 'Review profiles', '/admin/profiles');

                return $profile;
            }
            if (! in_array($profile->status, ['draft', 'rejected'], true)) {
                throw ValidationException::withMessages(['step' => 'This profile is not open for onboarding changes.']);
            }
            if ($step > $profile->next_step) {
                throw ValidationException::withMessages(['step' => 'Complete the preceding steps first.']);
            }

            $saved = $profile->answers ?? [];
            if ($step === self::REVIEW_STEP) {
                $profile->fill([
                    'status' => 'pending',
                    'display_name' => $saved[1]['display_name'],
                    'date_of_birth' => $saved[1]['date_of_birth'],
                    'gender' => $saved[1]['gender'],
                    'city' => $saved[3]['city'],
                    'marriage_status' => $saved[3]['marriage_status'] ?? null,
                    'education' => $saved[3]['education'] ?? null,
                    'occupation' => $saved[3]['occupation'] ?? null,
                    'discoverable' => (bool) $saved[6]['discoverable'],
                    'submitted_at' => now(),
                ]);
                $profile->reviewed_at = null;
                $saved[$step] = ['consent_at' => now()->toISOString()];
            } else {
                $saved[$step] = in_array($step, [4, 5], true) ? array_replace($saved[$step] ?? [], $answers) : $answers;
                $profile->status = 'draft';
                $profile->next_step = max($step + 1, $profile->next_step);
            }
            $profile->answers = $saved;
            $profile->save();

            if ($step === self::REVIEW_STEP) {
                $mail = app(\App\Modules\Notification\SiteEmails::class);
                $mail->member($user->id, 'We’ve received your profile for review', 'Your profile is in the review queue. We’ll email you when a decision is made.', 'View my profile', '/profile');
                $mail->staff($user->brand_id, ['brand_admin', 'moderator'], 'Profile ready for review', 'A member submitted a profile. Open the review queue to record a decision.', 'Review profiles', '/admin/profiles');
            }

            return $profile;
        }, 3);

        return $this->response($user, $profile);
    }

    public function visibility(Request $request): JsonResponse
    {
        $data = $request->validate(['discoverable' => ['required', 'boolean']]);
        $visibility = ['discoverable' => (bool) $data['discoverable']];

        return $this->updateApproved($request->user(), 6, $visibility, $visibility);
    }

    public function preferences(Request $request): JsonResponse
    {
        return $this->updateApproved($request->user(), 7, $request->validate($this->rules(7, $request)));
    }

    public function biodata(Request $request): JsonResponse
    {
        return $this->updateApproved($request->user(), 4, $request->validate($this->biodataRules()), merge: true);
    }

    public function porutham(Request $request): JsonResponse
    {
        $data = $request->validate([
            'porutham_enabled' => ['required', 'boolean'],
            'nakshatra' => ['nullable', 'required_if:porutham_enabled,true', 'integer', 'between:0,26'],
            'nakshatra_pada' => ['nullable', 'required_if:porutham_enabled,true', 'integer', 'between:1,4'],
        ]);

        return $this->updateApproved($request->user(), 5, $data, merge: true);
    }

    private function updateApproved(User $user, int $step, array $details, array $attributes = [], bool $merge = false): JsonResponse
    {
        $profile = DB::transaction(function () use ($user, $step, $details, $attributes, $merge) {
            $profile = $user->profile()->where('status', 'approved')->lockForUpdate()->firstOrFail();
            $answers = $profile->answers ?? [];
            $answers[$step] = $merge ? array_replace($answers[$step] ?? [], $details) : $details;
            $profile->update(['answers' => $answers] + $attributes);

            return $profile;
        }, 3);

        return $this->response($user, $profile);
    }

    private function biodataRules(): array
    {
        return [
            'father_name' => ['nullable', 'string', 'max:80'],
            'mother_name' => ['nullable', 'string', 'max:80'],
            'brothers' => ['nullable', 'string', 'max:160'],
            'sisters' => ['nullable', 'string', 'max:160'],
            'permanent_address' => ['nullable', 'string', 'max:180'],
            'residential_address' => ['nullable', 'string', 'max:180'],
        ];
    }

    private function response(User $user, ?Profile $profile): JsonResponse
    {
        return response()->json([
            'id' => $profile?->public_id,
            'profile_code' => $profile?->profile_code,
            'display_name' => $profile?->display_name ?? data_get($profile?->answers, '1.display_name'),
            'email' => $user->email,
            'mobile_verified' => $user->mobile_verified_at !== null,
            'status' => $profile?->status ?? 'draft',
            'next_step' => $profile?->next_step ?? 1,
            'contact_sharing' => (bool) $profile?->contact_sharing,
            'discoverable' => (bool) $profile?->discoverable,
            'search_listing_enabled' => $profile?->search_listing_opted_in_at !== null,
            'public_details_enabled' => (bool) $profile?->public_details_enabled,
            'public_community_enabled' => (bool) $profile?->public_community_enabled,
            'answers' => (object) ($profile?->answers ?? []),
        ])->header('Cache-Control', 'no-store');
    }

    private function preferenceRules(Request $request): array
    {
        $rules = [
            'age_min' => ['nullable', 'required_with:age_max', 'integer', 'between:21,120'],
            'age_max' => ['nullable', 'required_with:age_min', 'integer', 'between:21,120', 'gte:age_min'],
        ];
        $choices = [
            'preferred_city' => ['string', 'max:80'],
            'preferred_education' => ['string', 'max:100'],
            'preferred_occupation' => ['string', 'max:100'],
            'preferred_language' => ['string', 'max:60'],
            'preferred_diet' => ['string', Rule::in(['vegetarian', 'vegan', 'nonvegetarian'])],
        ];
        foreach ($choices as $name => $itemRules) {
            if (is_array($request->input($name))) {
                $rules[$name] = ['array', 'list', 'max:100'];
                $rules[$name.'.*'] = ['required', ...$itemRules];
            } else {
                $rules[$name] = ['nullable', ...$itemRules];
            }
        }

        return $rules;
    }

    private function rules(int $step, Request $request): array
    {
        $flexible = function (string $name, int $max) use ($request): array {
            return is_array($request->input($name))
                ? ['nullable', 'array', 'list', 'max:20']
                : ['nullable', 'string', 'max:'.$max];
        };

        return match ($step) {
            1 => [
                'display_name' => ['required', 'string', 'max:50'],
                'date_of_birth' => ['required', 'date_format:Y-m-d', 'after:1900-01-01',
                    'before_or_equal:'.now()->subYearsNoOverflow(config('matrimony.minimum_age'))->toDateString()],
                'gender' => ['required', Rule::in(['woman', 'man', 'nonbinary', 'undisclosed'])],
            ],
            2 => [
                'mother_tongue' => ['nullable', 'string', 'max:60'],
                'religion' => ['nullable', 'string', 'max:80'],
                'community' => ['nullable', 'string', 'max:80'],
                'sub_community' => ['nullable', 'string', 'max:80'],
            ],
            3 => [
                'city' => ['required', 'string', 'max:80'],
                'marriage_status' => ['nullable', 'string', 'max:20'],
                'education' => ['nullable', 'string', 'max:100'],
                'occupation' => ['nullable', 'string', 'max:100'],
            ],
            4 => [
                'father_name' => ['nullable', 'string', 'max:80'],
                'mother_name' => ['nullable', 'string', 'max:80'],
                'brothers' => ['nullable', 'string', 'max:40'],
                'sisters' => ['nullable', 'string', 'max:40'],
                'permanent_address' => ['nullable', 'string', 'max:180'],
                'residential_address' => ['nullable', 'string', 'max:180'],
                'family_summary' => $flexible('family_summary', 80),
                'lifestyle_summary' => $flexible('lifestyle_summary', 80),
                'diet' => ['nullable', Rule::in(['vegetarian', 'vegan', 'nonvegetarian'])],
                'interests' => $flexible('interests', 60),
            ],
            5 => [
                'birth_time' => ['nullable', 'date_format:H:i'],
                'birth_city' => ['nullable', 'string', 'max:80'],
            ] + \App\Modules\Matchmaking\BirthOptions::rules(),
            6 => ['discoverable' => ['required', 'boolean']],
            7 => $this->preferenceRules($request),
            8 => ['consent' => ['required', 'accepted']],
        };
    }
}
