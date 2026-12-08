<?php

namespace App\Modules\Profile;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class Privacy
{
    public function blocks(Request $request): JsonResponse
    {
        $user = $request->user();
        $rows = DB::table('blocked_users')->join('profiles', 'profiles.user_id', '=', 'blocked_users.blocked_id')
            ->where('blocked_users.blocker_id', $user->id)->where('profiles.brand_id', $user->brand_id)
            ->latest('blocked_users.created_at')->get(['profiles.public_id as id', 'profiles.profile_code', 'profiles.display_name as name']);

        return response()->json(['data' => $rows])->header('Cache-Control', 'no-store');
    }

    public function unblock(Request $request, string $profile): Response
    {
        $user = $request->user();
        $target = Profile::query()->where('brand_id', $user->brand_id)->where('public_id', $profile)->value('user_id');
        if ($target) {
            DB::transaction(function () use ($user, $target) {
                DB::table('blocked_users')->where('blocker_id', $user->id)->where('blocked_id', $target)->delete();
            }, 3);
        }

        return response()->noContent();
    }

    public function deactivate(Request $request): JsonResponse
    {
        $request->validate(['confirm' => ['required', 'accepted']]);
        $user = $request->user();
        DB::transaction(function () use ($user) {
            User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $profile = $user->profile()->lockForUpdate()->firstOrFail();
            if ($profile->status === 'deactivated') {
                return;
            }
            abort_unless(in_array($profile->status, ['draft', 'pending', 'approved', 'rejected'], true), 409);
            $profile->forceFill(['deactivated_from' => $profile->status, 'status' => 'deactivated'])->save();
            DB::table('leads')->where('user_id', $user->id)->whereNotNull('consent_at')
                ->update(['consent_at' => null, 'assigned_to' => null, 'status' => 'withdrawn', 'updated_at' => now()]);
            $user->tokens()->delete();
        }, 3);

        return response()->json(['status' => 'deactivated']);
    }

    public function resume(Request $request): JsonResponse
    {
        $user = $request->user();
        $profile = DB::transaction(function () use ($user) {
            User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $profile = $user->profile()->where('status', 'deactivated')->lockForUpdate()->firstOrFail();
            abort_unless(in_array($profile->deactivated_from, ['draft', 'pending', 'approved', 'rejected'], true), 409);
            $profile->forceFill(['status' => $profile->deactivated_from, 'deactivated_from' => null])->save();

            return $profile;
        }, 3);

        return response()->json(['status' => $profile->status]);
    }
}
