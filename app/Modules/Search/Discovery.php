<?php

namespace App\Modules\Search;

use App\Modules\Boost\Placement;
use App\Modules\Profile\MemberPair;
use App\Modules\Profile\Photo;
use App\Modules\Profile\Profile;
use App\Modules\Subscription\Entitlements;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class Discovery
{
    public function search(Request $request, ProfileDiscovery $discovery, Placement $placement, DiscoveryFilters $criteria): JsonResponse
    {
        $filters = $request->validate(['cursor' => ['nullable', 'string', 'max:500']] + $criteria->rules());
        $user = $request->user();
        abort_unless($user->profile?->status === 'approved', 403, 'Your profile needs approval before you can browse.');

        $eligible = $criteria->apply($discovery->visibleTo($user), $filters);
        $profiles = (clone $eligible)->orderByDesc('id')->cursorPaginate(24);
        $featured = empty($filters['cursor']) ? $placement->featured($eligible, $user, $discovery) : [];

        return response()->json([
            'data' => $profiles->getCollection()->map($discovery->card(...))->values(),
            'next_cursor' => $profiles->nextCursor()?->encode(),
        ] + ($featured ? ['featured' => $featured] : []) + ($request->boolean('include_own_profile') && empty($filters['cursor'])
            ? ['own_profile' => $discovery->card($user->profile->loadMissing('previewPhoto'))] : []))->header('Cache-Control', 'no-store');
    }

    public function show(Request $request, string $profile, ProfileDiscovery $discovery, Entitlements $entitlements): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->profile?->status === 'approved', 403);
        $candidate = $discovery->visibleTo($user)->byReference($profile)->firstOrFail();
        $gallery = Photo::query()->where('brand_id', $candidate->brand_id)->where('user_id', $candidate->user_id)
            ->where('visibility', 'members')->where('status', 'approved')
            ->orderByDesc('is_primary')->orderBy('id')->pluck('public_id');
        $membership = $entitlements->membership($user->id);
        $conversation = DB::table('interests')
            ->where('interests.brand_id', $user->brand_id)
            ->where('interests.status', 'accepted')
            ->where('interests.pair_low', min($user->id, $candidate->user_id))
            ->where('interests.pair_high', max($user->id, $candidate->user_id))
            ->join('conversations', 'conversations.interest_id', '=', 'interests.id')
            ->value('conversations.public_id');

        return response()->json($discovery->full($candidate) + [
            'gallery' => $gallery,
            'messaging' => [
                'enabled' => $membership !== null,
                'plan' => $membership?->product_name,
                'upgrade' => $membership === null,
            ],
            'conversation' => $conversation,
        ])->header('Cache-Control', 'no-store');
    }

    public function block(Request $request, string $profile, MemberPair $pair): Response
    {
        $user = $request->user();
        abort_unless($user->profile?->status === 'approved', 403);
        $target = Profile::query()->where('brand_id', $user->brand_id)
            ->where('status', 'approved')->where('user_id', '!=', $user->id)
            ->where('public_id', $profile)->firstOrFail();

        DB::transaction(function () use ($pair, $user, $target) {
            $pair->lock($user, $target->user_id);
            $current = $pair->approved($target->user_id, $user->brand_id);
            $related = DB::table('interests')->where('brand_id', $user->brand_id)
                ->where('pair_low', min($user->id, $target->user_id))->where('pair_high', max($user->id, $target->user_id))->exists();
            abort_unless($current->discoverable || $related, 404);
            DB::table('blocked_users')->upsert(
                ['blocker_id' => $user->id, 'blocked_id' => $target->user_id, 'created_at' => now()],
                ['blocker_id', 'blocked_id'],
                ['blocker_id']
            );
        }, 3);

        return response()->noContent();
    }
}
