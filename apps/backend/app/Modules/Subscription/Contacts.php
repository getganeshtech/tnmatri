<?php

namespace App\Modules\Subscription;

use App\Models\User;
use App\Modules\Profile\MemberPair;
use App\Modules\Profile\Profile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class Contacts
{
    public function settings(Request $request): JsonResponse
    {
        $data = $request->validate(['share_email' => ['required', 'boolean']]);
        $user = $request->user();
        DB::transaction(function () use ($user, $data) {
            User::query()->lockForUpdate()->findOrFail($user->id);
            $profile = $user->profile()->where('status', 'approved')->firstOrFail();
            $profile->update(['contact_sharing' => (bool) $data['share_email']]);
        }, 3);

        return response()->json(['contact_sharing' => (bool) $data['share_email']]);
    }

    public function unlock(Request $request, string $profile, MemberPair $pair, Entitlements $entitlements): JsonResponse
    {
        $user = $request->user();
        $target = Profile::query()->where('brand_id', $user->brand_id)->where('public_id', $profile)->firstOrFail();
        $email = DB::transaction(function () use ($user, $target, $pair, $entitlements) {
            $pair->lock($user, $target->user_id);
            $peer = $pair->allowed($user, $target->user_id);
            $connection = DB::table('interests')->where('brand_id', $user->brand_id)->where('status', 'accepted')
                ->where('pair_low', min($user->id, $peer->user_id))->where('pair_high', max($user->id, $peer->user_id))->exists();
            abort_unless($connection && $peer->contact_sharing, 403, 'This connection has not enabled email sharing.');
            $email = User::query()->whereKey($peer->user_id)->whereNotNull('email_verified_at')->value('email');
            abort_unless($email, 404);
            $membership = $entitlements->membership($user->id, forUpdate: true);
            abort_unless($membership, 409, 'An active membership with contact credits is required.');
            $keys = ['viewer_id' => $user->id, 'recipient_id' => $peer->user_id, 'subscription_id' => $membership->id];
            if (! DB::table('contact_unlocks')->where($keys)->exists()) {
                abort_unless($membership->contact_remaining > 0, 409, 'You have no contact credits left in this membership.');
                DB::table('subscriptions')->where('id', $membership->id)->decrement('contact_remaining');
                DB::table('contact_unlocks')->insert($keys + ['created_at' => now()]);
            }

            return $email;
        }, 3);

        return response()->json(['email' => $email])->header('Cache-Control', 'no-store');
    }
}
