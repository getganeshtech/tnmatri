<?php

namespace App\Modules\Profile;

use App\Models\User;
use App\Modules\Search\ProfileDiscovery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class Visits
{
    private const RETENTION_DAYS = 30;

    public function index(Request $request, ProfileDiscovery $discovery): JsonResponse
    {
        $user = $request->user();
        $profile = $user->profile;
        if ($request->boolean('summary')) {
            $total = $profile?->status === 'approved' && $profile->share_visits && $profile->discoverable
                ? $this->visibleVisits($user, $discovery)->count()
                : 0;

            return response()->json(['total' => $total])->header('Cache-Control', 'no-store');
        }
        abort_unless($profile?->status === 'approved', 403);

        $visits = [];
        if ($profile->share_visits && $profile->discoverable) {
            $visits = $this->visibleVisits($user, $discovery)
                ->latest('visited_at')->orderByDesc('profiles.id')->limit(50)
                ->get(['profiles.*', 'profile_views.visited_at'])
                ->map(fn (Profile $visitor) => [
                    'profile' => $discovery->card($visitor),
                    'visited_at' => $visitor->visited_at,
                ]);
        }

        return response()->json([
            'sharing' => $profile->share_visits,
            'discoverable' => $profile->discoverable,
            'data' => $visits,
        ])->header('Cache-Control', 'no-store');
    }

    private function visibleVisits(User $user, ProfileDiscovery $discovery): Builder
    {
        return $discovery->visibleTo($user)
            ->where('profiles.share_visits', true)
            ->join('profile_views', 'profile_views.viewer_id', '=', 'profiles.user_id')
            ->where('profile_views.viewed_id', $user->id)
            ->where('profile_views.visited_at', '>=', now()->subDays(self::RETENTION_DAYS));
    }

    public function settings(Request $request): Response
    {
        $user = $request->user();
        $sharing = $request->validate(['share_visits' => ['required', 'boolean']])['share_visits'];
        DB::transaction(function () use ($user, $sharing): void {
            User::query()->lockForUpdate()->findOrFail($user->id);
            $profile = $user->profile()->lockForUpdate()->firstOrFail();
            abort_unless($profile->status === 'approved', 403);
            $profile->forceFill(['share_visits' => (bool) $sharing])->save();
            if (! $sharing) {
                DB::table('profile_views')->where('viewer_id', $user->id)->orWhere('viewed_id', $user->id)->delete();
            }
        }, 3);

        return response()->noContent();
    }

    public function record(Request $request, string $profile, ProfileDiscovery $discovery, MemberPair $pair): Response
    {
        $user = $request->user();
        if (! $user->profile?->share_visits || ! $user->profile->discoverable || $user->profile->status !== 'approved') {
            return response()->noContent();
        }
        $peer = $discovery->visibleTo($user)->byReference($profile)->first();
        if (! $peer?->share_visits) {
            return response()->noContent();
        }

        DB::transaction(function () use ($user, $peer, $pair): void {
            $pair->lock($user, $peer->user_id);
            $candidate = $pair->allowed($user, $peer->user_id, requireVisible: true);
            if ($candidate->share_visits && $user->profile()->value('share_visits')) {
                DB::table('profile_views')->upsert([
                    'viewer_id' => $user->id, 'viewed_id' => $candidate->user_id, 'visited_at' => now(),
                ], ['viewer_id', 'viewed_id'], ['visited_at']);
            }
        }, 3);

        return response()->noContent();
    }

    public function prune(): void
    {
        DB::table('profile_views')->where('visited_at', '<', now()->subDays(self::RETENTION_DAYS))->delete();
    }
}
