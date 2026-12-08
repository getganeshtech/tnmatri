<?php

namespace App\Modules\Boost;

use App\Models\User;
use App\Modules\Matchmaking\PreferenceScore;
use App\Modules\Profile\MemberPair;
use App\Modules\Profile\Profile;
use App\Modules\Search\ProfileDiscovery;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class Placement
{
    public function __construct(private PreferenceScore $score) {}

    public function featured(Builder $eligible, User $viewer, ProfileDiscovery $discovery): array
    {
        $profiles = $this->activeBoosts($eligible)
            ->oldest('boost_orders.starts_at')->orderBy('boost_orders.id')->limit(60)
            ->get(['profiles.*', 'boost_orders.id AS active_boost'])
            ->filter(fn (Profile $candidate) => $this->score->eligibleForPlacement($viewer->profile, $candidate))
            ->unique('public_id')->take(3);

        foreach ($profiles as $profile) {
            $this->record('boost_impressions', $profile->active_boost, $viewer->id);
        }

        return $profiles->map($discovery->card(...))->values()->all();
    }

    public function nextPurchased(Request $request, ProfileDiscovery $discovery): JsonResponse
    {
        $viewer = $request->user();
        abort_unless($viewer->profile?->status === 'approved', 403);
        $after = $request->validate(['after' => ['nullable', 'ulid']])['after'] ?? null;
        $eligible = $this->activeBoosts($discovery->visibleTo($viewer))
            ->join('orders', 'orders.id', '=', 'boost_orders.order_id')
            ->where('orders.brand_id', $viewer->brand_id)->where('orders.status', 'paid')
            ->select('profiles.*', 'boost_orders.id AS active_boost', 'boost_orders.ends_at AS boost_ends_at');
        $matches = fn (Builder $query) => $query->lazyById(30, 'profiles.public_id', 'public_id')
            ->first(fn (Profile $candidate) => $this->score->eligibleForPlacement($viewer->profile, $candidate));

        $profile = $after ? $matches((clone $eligible)->where('profiles.public_id', '>', $after)) : $matches($eligible);
        if (! $profile && $after) {
            $profile = $matches($eligible->where('profiles.public_id', '<=', $after));
        }
        if ($profile) {
            $this->record('boost_impressions', $profile->active_boost, $viewer->id);
        }

        return response()->json(['data' => $profile ? $discovery->card($profile) + [
            'expires_at' => CarbonImmutable::parse($profile->boost_ends_at)->toISOString(),
        ] : null])->header('Cache-Control', 'no-store');
    }

    public function click(Request $request, string $profile, ProfileDiscovery $discovery, MemberPair $pair): Response
    {
        $viewer = $request->user();
        $target = $discovery->visibleTo($viewer)->where('public_id', $profile)->firstOrFail();
        DB::transaction(function () use ($viewer, $target, $pair) {
            $pair->lock($viewer, $target->user_id);
            $profile = $pair->allowed($viewer, $target->user_id);
            abort_unless($profile->discoverable && $this->score->eligibleForPlacement($viewer->profile, $profile), 404);
            $boost = DB::table('boost_orders')->join('boost_impressions', 'boost_impressions.boost_order_id', '=', 'boost_orders.id')
                ->where('boost_orders.user_id', $profile->user_id)->where('boost_impressions.viewer_id', $viewer->id)
                ->where('boost_orders.starts_at', '<=', now())->where('boost_orders.ends_at', '>', now())->value('boost_orders.id');
            abort_unless($boost, 404);
            $this->record('boost_clicks', $boost, $viewer->id);
        }, 3);

        return response()->noContent();
    }

    private function record(string $metric, int $boostId, int $viewerId): void
    {
        DB::table($metric)->upsert(
            ['boost_order_id' => $boostId, 'viewer_id' => $viewerId, 'created_at' => now()],
            ['boost_order_id', 'viewer_id'],
            ['viewer_id'],
        );
    }

    private function activeBoosts(Builder $eligible): Builder
    {
        $now = now();

        return $eligible->join('boost_orders', 'boost_orders.user_id', '=', 'profiles.user_id')
            ->where('boost_orders.starts_at', '<=', $now)->where('boost_orders.ends_at', '>', $now);
    }
}
