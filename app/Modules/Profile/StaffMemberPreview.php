<?php

namespace App\Modules\Profile;

use App\Filament\StaffUser;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\PersonalAccessToken;

class StaffMemberPreview
{
    private const SESSION_KEY = 'matrimony.staff_member_preview';

    public function start(StaffUser $staff, Profile $profile, Request $request): RedirectResponse
    {
        abort_unless($staff->allows('brand_admin'), 403);
        abort_if($request->session()->has(self::SESSION_KEY), 409, 'End the current member preview first.');
        $previousMemberToken = $request->session()->get('matrimony.member_token');

        [$member, $token] = DB::transaction(function () use ($staff, $profile) {
            $actor = StaffUser::query()->where('active', true)->where('role', 'brand_admin')
                ->lockForUpdate()->findOrFail($staff->id);
            abort_unless((int) $actor->brand_id === (int) $profile->brand_id, 403);
            $record = Profile::query()->where('brand_id', $actor->brand_id)
                ->whereKey($profile->id)->lockForUpdate()->firstOrFail();
            abort_if($record->status === 'deleted', 404);
            $member = User::query()->where('brand_id', $actor->brand_id)
                ->lockForUpdate()->findOrFail($record->user_id);
            $token = $member->createToken('staff-member-preview', ['*'], now()->addMinutes(20));

            DB::table('audit_logs')->insert([
                'brand_id' => $actor->brand_id,
                'staff_user_id' => $actor->id,
                'subject_public_id' => $record->public_id,
                'action' => 'profile.staff-preview-started',
                'created_at' => now(),
            ]);

            return [$member, $token];
        }, 3);

        $request->session()->regenerate();
        $request->session()->put('matrimony.member_token', $token->plainTextToken);
        $request->session()->put(self::SESSION_KEY, [
            'staff_id' => $staff->id,
            'brand_id' => $staff->brand_id,
            'profile_public_id' => $profile->public_id,
            'profile_code' => $profile->profile_code,
            'token_id' => $token->accessToken->getKey(),
            'previous_member_token' => $previousMemberToken,
        ]);

        return redirect('/dashboard')->with('success', 'Staff member preview started. It ends after 20 minutes.');
    }

    public function stop(Request $request): RedirectResponse
    {
        $preview = $request->session()->get(self::SESSION_KEY, []);
        if ($tokenId = $preview['token_id'] ?? null) {
            PersonalAccessToken::query()->whereKey($tokenId)->delete();
        }

        $staff = Auth::guard('staff')->user();
        if ($staff instanceof StaffUser && $staff->allows('brand_admin')
            && (int) $staff->id === (int) ($preview['staff_id'] ?? 0)
            && (int) $staff->brand_id === (int) ($preview['brand_id'] ?? 0)
            && filled($preview['profile_public_id'] ?? null)) {
            DB::table('audit_logs')->insert([
                'brand_id' => $staff->brand_id,
                'staff_user_id' => $staff->id,
                'subject_public_id' => $preview['profile_public_id'],
                'action' => 'profile.staff-preview-ended',
                'created_at' => now(),
            ]);
        }

        $request->session()->forget(self::SESSION_KEY);
        if (filled($preview['previous_member_token'] ?? null)) {
            $request->session()->put('matrimony.member_token', $preview['previous_member_token']);
        } else {
            $request->session()->forget('matrimony.member_token');
        }
        $request->session()->regenerate();

        $profileCode = $preview['profile_code'] ?? null;
        if ($staff instanceof StaffUser && $staff->allows('brand_admin')
            && is_string($profileCode) && preg_match('/\ATN-MAT-[0-9]{8}\z/', $profileCode)) {
            return redirect('/admin/profile-directory/'.rawurlencode($profileCode))
                ->with('success', 'Member preview ended.');
        }

        return redirect('/admin/login')->with('success', 'Member preview ended.');
    }
}
