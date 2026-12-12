<?php

namespace App\Modules\Profile;

use App\Filament\StaffUser;
use App\Models\User;
use App\Modules\Brand\Brand;
use App\Modules\Notification\Inbox;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class Moderation
{
    public const EDITABLE_ANSWER_FIELDS = [
        'display_name' => 1, 'date_of_birth' => 1, 'gender' => 1,
        'mother_tongue' => 2, 'religion' => 2, 'community' => 2, 'sub_community' => 2,
        'city' => 3, 'marriage_status' => 3, 'education' => 3, 'occupation' => 3,
        'diet' => 4, 'father_name' => 4, 'mother_name' => 4, 'brothers' => 4,
        'sisters' => 4, 'family_summary' => 4, 'lifestyle_summary' => 4, 'interests' => 4,
        'birth_time' => 5, 'birth_city' => 5, 'nakshatra' => 5, 'rasi' => 5, 'nakshatra_pada' => 5,
    ];

    public const EDITABLE_COLUMNS = [
        'display_name', 'date_of_birth', 'gender', 'city', 'education', 'occupation', 'marriage_status',
    ];

    public function decide(StaffUser $staff, int $profileId, string $status): void
    {
        abort_unless(in_array($status, ['approved', 'rejected'], true), 422);

        $this->change($staff, $profileId, function (Profile $profile) use ($status) {
            if ($profile->status !== 'pending') {
                throw ValidationException::withMessages(['status' => 'This profile has already been reviewed.']);
            }
            if ($status === 'approved' && $profile->reviewed_at === null) {
                throw ValidationException::withMessages(['status' => 'Record the profile review before approving it.']);
            }

            $profile->update(['status' => $status]);
            app(Inbox::class)->record($profile->user_id, 'profile_'.$status, $profile->public_id);
            $approved = $status === 'approved';
            app(\App\Modules\Notification\SiteEmails::class)->member($profile->user_id,
                $approved ? 'Your profile is approved' : 'Please update your profile',
                $approved ? 'Your profile has been approved. Sign in to explore matches.' : 'Your profile needs changes before it can be approved. Review your details before resubmitting.',
                $approved ? 'Explore matches' : 'Update my profile', $approved ? '/matches' : '/profile');

            return $status;
        });
    }

    public function review(StaffUser $staff, int $profileId): void
    {
        $this->change($staff, $profileId, function (Profile $profile) {
            abort_unless($profile->status === 'pending', 409);
            if ($profile->reviewed_at !== null) {
                return null;
            }
            $profile->forceFill(['reviewed_at' => now()])->save();

            return 'reviewed';
        });
    }

    public function edit(StaffUser $staff, int $profileId, array $data): void
    {
        $this->change($staff, $profileId, function (Profile $profile) use ($data) {
            abort_if($profile->status === 'deleted', 409);
            $required = $profile->submitted_at || in_array($profile->status, ['pending', 'approved'], true)
                ? 'required' : 'nullable';
            $fields = Validator::make($data, [
                'display_name' => [$required, 'string', 'max:50'],
                'city' => [$required, 'string', 'max:80'],
                'education' => ['nullable', 'string', 'max:100'],
                'occupation' => ['nullable', 'string', 'max:100'],
            ])->validate();
            $answers = $profile->answers ?? [];
            foreach ($fields as $name => $value) {
                $step = $name === 'display_name' ? 1 : 3;
                if ($value !== ($answers[$step][$name] ?? null)) {
                    $answers[$step][$name] = $value;
                }
            }
            $profile->fill($fields);
            if (! $profile->isDirty() && $answers === $profile->answers) {
                return null;
            }
            $profile->forceFill(['answers' => $answers, 'reviewed_at' => null])->save();

            return 'edited';
        });
    }

    public function editFull(StaffUser $staff, int $profileId, array $data): void
    {
        Validator::make($data, ['sub_community' => ['nullable', 'string', 'max:80']] + \App\Modules\Matchmaking\BirthOptions::rules())->validate();

        $this->change($staff, $profileId, function (Profile $profile) use ($data) {
            abort_if($profile->status === 'deleted', 409);
            $answers = $profile->answers ?? [];
            $original = $answers;
            $columns = [];

            foreach (self::EDITABLE_ANSWER_FIELDS as $field => $step) {
                if (! array_key_exists($field, $data)) {
                    continue;
                }
                $value = $data[$field] === '' ? null : $data[$field];
                if (in_array($field, ['brothers', 'sisters'], true) && is_string($value)) {
                    $value = match (mb_strtolower(trim($value))) {
                        'one elder' => 'one_elder',
                        'one younger' => 'one_younger',
                        'four plus', '4 or more' => 'four_plus',
                        default => $value,
                    };
                }
                $current = $answers[$step][$field] ?? null;

                if ($value !== $current) {
                    if ($value === null) {
                        unset($answers[$step][$field]);
                    } else {
                        $answers[$step][$field] = $value;
                    }
                }
                if (in_array($field, self::EDITABLE_COLUMNS, true)) {
                    $columns[$field] = $value;
                }
            }

            if ($answers === $original) {
                $columns = [];
            }

            $profile->fill($columns);
            $profile->forceFill(['answers' => $answers, 'reviewed_at' => null])->save();

            return 'edited';
        });
    }

    public function restrict(StaffUser $staff, int $profileId, string $status): void
    {
        abort_unless(in_array($status, ['blocked', 'suspended', 'deleted'], true), 422);
        $this->change($staff, $profileId, function (Profile $profile) use ($status) {
            abort_if($profile->status === 'deleted', 409);
            if ($status !== 'deleted') {
                abort_if(in_array($profile->status, ['blocked', 'suspended'], true), 409);
            }
            $origin = $status === 'deleted' ? 'deleted_from' : 'restricted_from';
            $profile->forceFill([$origin => $profile->status, 'status' => $status, 'reviewed_at' => null])->save();
            if (in_array($status, Profile::STAFF_LOCKED, true)) {
                $profile->user->tokens()->delete();
            }

            return $status;
        }, $status === 'deleted');
    }

    public function restore(StaffUser $staff, int $profileId, bool $deleted = false): void
    {
        $this->change($staff, $profileId, function (Profile $profile) use ($deleted) {
            if ($deleted) {
                abort_unless($profile->status === 'deleted' && $profile->deleted_from, 409);
                $profile->forceFill(['status' => $profile->deleted_from, 'deleted_from' => null])->save();
            } else {
                abort_unless(in_array($profile->status, ['blocked', 'suspended'], true) && $profile->restricted_from, 409);
                $profile->forceFill(['status' => $profile->restricted_from, 'restricted_from' => null])->save();
            }

            return 'restored';
        }, $deleted);
    }

    private function change(StaffUser $staff, int $profileId, callable $update, bool $adminOnly = false): void
    {
        DB::transaction(function () use ($staff, $profileId, $update, $adminOnly) {
            $actor = StaffUser::query()->lockForUpdate()->find($staff->id);
            $roles = $adminOnly ? ['brand_admin'] : ['moderator', 'brand_admin'];
            abort_unless($actor?->allows(...$roles), 403);
            abort_unless(Brand::query()->whereKey($actor->brand_id)->where('active', true)->exists(), 403);

            $profiles = Profile::query()->where('brand_id', $actor->brand_id);
            $owner = (clone $profiles)->findOrFail($profileId)->user_id;
            User::query()->lockForUpdate()->findOrFail($owner);
            $profile = $profiles->lockForUpdate()->findOrFail($profileId);
            $action = $update($profile);
            if ($action === null) {
                return;
            }
            DB::table('audit_logs')->insert([
                'brand_id' => $actor->brand_id,
                'staff_user_id' => $actor->id,
                'subject_public_id' => $profile->public_id,
                'action' => 'profile.'.$action,
                'created_at' => now(),
            ]);
        }, 3);
    }
}
