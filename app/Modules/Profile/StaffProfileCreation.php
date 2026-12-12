<?php

namespace App\Modules\Profile;

use App\Filament\StaffUser;
use App\Models\User;
use App\Modules\Brand\Brand;
use App\Modules\Payment\ManualPaymentRequests;
use App\Modules\Payment\Order;
use App\Modules\Payment\OrderCatalog;
use App\Modules\Subscription\Entitlements;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class StaffProfileCreation
{
    public function create(StaffUser $staff, array $data): Profile
    {
        abort_unless($staff->allows('brand_admin'), 403);
        $data['email'] = Str::lower(trim($data['email'] ?? ''));
        $data['mobile'] = preg_replace('/[ ()-]+/', '', $data['mobile'] ?? '');
        Validator::make($data, [
            'email' => ['required', 'email:rfc', 'max:190', Rule::unique('users')->where('brand_id', $staff->brand_id)],
            'mobile' => ['required', 'regex:/\A\+?[1-9][0-9]{7,14}\z/'],
            'password' => ['required', 'string', 'min:12', function ($attribute, $value, $fail) {
                if (strlen($value) > 72) {
                    $fail('Use a password of at most 72 bytes.');
                }
            }],
            'consent' => ['accepted'],
            'activate' => ['sometimes', 'boolean'],
            'discoverable' => ['sometimes', 'boolean'],
            'display_name' => ['required', 'string', 'max:50'],
            'gender' => ['required', Rule::in(['woman', 'man', 'nonbinary', 'undisclosed'])],
            'date_of_birth' => ['required', 'date_format:Y-m-d', 'after_or_equal:1900-01-01', 'before_or_equal:'.now()->subYearsNoOverflow(config('matrimony.minimum_age'))->toDateString()],
            'city' => ['required', 'string', 'max:80'],
            'photos' => ['nullable', 'array', 'max:'.Photos::MAX_PHOTOS],
            'photos.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:4096', 'dimensions:max_width=6000,max_height=6000'],
            'package' => ['nullable', 'string', 'regex:/\A(?:membership|boost):[a-z0-9-]{1,40}\z/'],
        ] + \App\Modules\Matchmaking\BirthOptions::rules())->validate();

        $paths = [];
        try {
            return DB::transaction(function () use ($staff, $data, &$paths): Profile {
                $actor = StaffUser::query()->lockForUpdate()->findOrFail($staff->id);
                abort_unless($actor->allows('brand_admin') && Brand::whereKey($actor->brand_id)->where('active', true)->exists(), 403);
                $member = new User(['brand_id' => $actor->brand_id, 'email' => $data['email'], 'mobile' => $data['mobile'], 'password' => $data['password']]);
                $member->forceFill(['staff_provisioned' => true])->save();

                $active = (bool) ($data['activate'] ?? false);
                $discoverable = $active && (bool) ($data['discoverable'] ?? false);
                $answers = [6 => ['discoverable' => $discoverable], 8 => ['consent_at' => now()->toISOString()]];
                foreach (Moderation::EDITABLE_ANSWER_FIELDS + ['permanent_address' => 4, 'residential_address' => 4] as $field => $step) {
                    if (filled($data[$field] ?? null)) {
                        $answers[$step][$field] = $data[$field];
                    }
                }
                $profile = $member->profile()->create(array_intersect_key($data, array_flip(Moderation::EDITABLE_COLUMNS)) + [
                    'brand_id' => $actor->brand_id, 'public_id' => Str::ulid()->toString(), 'answers' => $answers,
                    'next_step' => Onboarding::REVIEW_STEP, 'status' => $active ? 'approved' : 'pending',
                    'submitted_at' => now(), 'discoverable' => $discoverable,
                ]);
                if ($active) {
                    $profile->forceFill(['reviewed_at' => now()])->save();
                }

                if (filled($data['package'] ?? null)) {
                    [$kind, $slug] = explode(':', $data['package'], 2);
                    if (! $active || ($kind === 'boost' && ! $discoverable)) {
                        throw ValidationException::withMessages(['package' => 'Activate the profile first. Boosts also require a discoverable profile.']);
                    }
                    $product = app(OrderCatalog::class)->snapshot($kind, $slug, $actor->brand_id);
                    $order = Order::create($product + ['public_id' => Str::ulid()->toString(), 'client_id' => Str::uuid()->toString(),
                        'brand_id' => $actor->brand_id, 'user_id' => $member->id, 'method' => ManualPaymentRequests::METHODS[$kind]]);
                    app(ManualPaymentRequests::class)->activate($actor, $order->id, $data, app(Entitlements::class));
                }

                foreach ($data['photos'] ?? [] as $file) {
                    $paths[] = app(Photos::class)->store($member, $file, 'members')->path;
                }
                DB::table('audit_logs')->insert(['brand_id' => $actor->brand_id, 'staff_user_id' => $actor->id,
                    'subject_public_id' => $profile->public_id, 'action' => $active ? 'profile.staff-created-and-activated' : 'profile.staff-created', 'created_at' => now()]);

                return $profile;
            });
        } catch (Throwable $error) {
            Storage::disk('local')->delete($paths);
            if ($error instanceof UniqueConstraintViolationException && User::where('brand_id', $staff->brand_id)->where('email', $data['email'])->exists()) {
                throw ValidationException::withMessages(['email' => 'That email already belongs to a member of this website.']);
            }
            throw $error;
        }
    }
}
