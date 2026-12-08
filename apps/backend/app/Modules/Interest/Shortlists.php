<?php

namespace App\Modules\Interest;

use App\Modules\Profile\MemberPair;
use App\Modules\Profile\Profile;
use App\Modules\Search\ProfileDiscovery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class Shortlists
{
    public function index(Request $request, ProfileDiscovery $discovery): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->profile?->status === 'approved', 403);
        $profiles = $discovery->visibleTo($user)
            ->join('shortlists', 'shortlists.saved_user_id', '=', 'profiles.user_id')->where('shortlists.user_id', $user->id)
            ->latest('shortlists.created_at')->orderByDesc('profiles.id')->limit(100)->get('profiles.*');

        return response()->json(['data' => $profiles->map($discovery->card(...))])->header('Cache-Control', 'no-store');
    }

    public function add(Request $request, ProfileDiscovery $discovery, MemberPair $pair): Response
    {
        $data = $request->validate(['profile_id' => ['required', 'ulid']]);
        $user = $request->user();
        $target = $discovery->visibleTo($user)->where('public_id', $data['profile_id'])->firstOrFail();
        DB::transaction(function () use ($user, $target, $pair) {
            $pair->lock($user, $target->user_id);
            abort_unless($pair->allowed($user, $target->user_id)->discoverable, 404);
            DB::table('shortlists')->upsert(
                ['user_id' => $user->id, 'saved_user_id' => $target->user_id, 'created_at' => now()],
                ['user_id', 'saved_user_id'],
                ['user_id'],
            );
        }, 3);

        return response()->noContent();
    }

    public function remove(Request $request, string $profile): Response
    {
        $user = $request->user();
        $target = Profile::query()->where('brand_id', $user->brand_id)->where('public_id', $profile)->value('user_id');
        if ($target) {
            DB::table('shortlists')->where('user_id', $user->id)->where('saved_user_id', $target)->delete();
        }

        return response()->noContent();
    }
}
