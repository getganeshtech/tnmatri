<?php

namespace App\Modules\Boost;

use App\Models\User;
use App\Modules\Subscription\Entitlements;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class Boosts
{
    public function index(Request $request, Entitlements $entitlements): JsonResponse
    {
        $userId = $request->user()->id;
        $boosts = DB::table('boost_orders')->leftJoin('orders', 'orders.id', '=', 'boost_orders.order_id')
            ->leftJoin('subscriptions', 'subscriptions.id', '=', 'boost_orders.subscription_id')
            ->where('boost_orders.user_id', $userId)->latest('boost_orders.id')->limit(100)
            ->select('boost_orders.public_id', 'boost_orders.duration_hours', 'boost_orders.starts_at', 'boost_orders.ends_at', 'orders.product_name', 'subscriptions.ends_at as membership_end')
            ->selectSub(DB::table('boost_impressions')->selectRaw('count(*)')
                ->whereColumn('boost_impressions.boost_order_id', 'boost_orders.id'), 'impressions')
            ->selectSub(DB::table('boost_clicks')->selectRaw('count(*)')
                ->whereColumn('boost_clicks.boost_order_id', 'boost_orders.id'), 'clicks')
            ->selectSub(DB::table('boost_clicks')->join('interests', 'interests.sender_id', '=', 'boost_clicks.viewer_id')->selectRaw('count(*)')
                ->whereColumn('boost_clicks.boost_order_id', 'boost_orders.id')->whereColumn('interests.recipient_id', 'boost_orders.user_id')
                ->whereColumn('interests.created_at', '>=', 'boost_clicks.created_at')->whereColumn('interests.created_at', '<', 'boost_orders.ends_at'), 'interests')
            ->get();
        $now = now()->toDateTimeString();
        $membership = $entitlements->membership($userId);

        return response()->json([
            'included_remaining' => $membership?->boost_remaining ?? 0,
            'data' => $boosts->map(fn ($row) => [
                'id' => $row->public_id, 'name' => $row->product_name ?? 'Membership boost',
                'duration_hours' => $row->duration_hours, 'starts_at' => $row->starts_at, 'ends_at' => $row->ends_at,
                'state' => match (true) {
                    $row->starts_at === null && $row->membership_end !== null && $row->membership_end <= $now => 'expired',
                    $row->starts_at === null => 'available',
                    $row->starts_at > $now => 'scheduled',
                    $row->ends_at <= $now => 'expired',
                    default => 'active',
                },
                'seconds_remaining' => $row->ends_at ? max(0, CarbonImmutable::parse($row->ends_at)->timestamp - now()->timestamp) : null,
                'metrics' => ['impressions' => (int) $row->impressions, 'clicks' => (int) $row->clicks, 'interests' => (int) $row->interests],
            ]),
        ])->header('Cache-Control', 'no-store');
    }

    public function claim(Request $request, Entitlements $entitlements): JsonResponse
    {
        $data = $request->validate(['client_id' => ['required', 'uuid']]);
        $user = $request->user();
        $id = DB::transaction(function () use ($user, $data, $entitlements) {
            User::query()->lockForUpdate()->findOrFail($user->id);
            abort_unless($user->profile?->status === 'approved', 403);
            $clientId = strtolower($data['client_id']);
            $existing = DB::table('boost_orders')->where('user_id', $user->id)->where('client_id', $clientId)->value('public_id');
            if ($existing) {
                return $existing;
            }
            $membership = $entitlements->membership($user->id, forUpdate: true);
            abort_unless($membership && $membership->boost_remaining > 0, 409, 'There are no included boosts to claim.');
            DB::table('subscriptions')->where('id', $membership->id)->decrement('boost_remaining');
            $id = Str::ulid()->toString();
            DB::table('boost_orders')->insert([
                'public_id' => $id, 'subscription_id' => $membership->id, 'user_id' => $user->id,
                'client_id' => $clientId, 'duration_hours' => 24, 'created_at' => now(), 'updated_at' => now(),
            ]);

            return $id;
        }, 3);

        return response()->json(['id' => $id, 'state' => 'available'])->header('Cache-Control', 'no-store');
    }

    public function schedule(Request $request, string $boost): JsonResponse
    {
        $data = $request->validate(['start_ist' => ['nullable', 'date_format:Y-m-d\TH:i']]);
        $user = $request->user();
        $now = now()->toImmutable();
        $start = isset($data['start_ist'])
            ? CarbonImmutable::createFromFormat('!Y-m-d\TH:i', $data['start_ist'], 'Asia/Kolkata')->utc()
            : $now;
        abort_if($start->lt($now) || $start->gt($now->addDays(30)), 422, 'Choose a start time within the next 30 days.');

        return DB::transaction(function () use ($user, $boost, $start, $now) {
            User::query()->lockForUpdate()->findOrFail($user->id);
            abort_unless($user->profile?->status === 'approved' && $user->profile->discoverable, 403, 'An approved, discoverable profile is required.');
            $boosts = DB::table('boost_orders')->where('user_id', $user->id);
            $grant = (clone $boosts)->where('public_id', $boost)->lockForUpdate()->first();
            abort_unless($grant, 404);
            abort_if($grant->starts_at !== null, 409, 'This boost has already been scheduled.');
            if ($grant->subscription_id) {
                $membership = DB::table('subscriptions')->where('id', $grant->subscription_id)->first();
                abort_unless($membership && $start->addHours($grant->duration_hours)->lte(CarbonImmutable::parse($membership->ends_at)), 409, 'This boost must finish before its membership expires.');
            }

            $ends = $start->addHours($grant->duration_hours);
            $conflict = (clone $boosts)->where('starts_at', '<', $ends)->where('ends_at', '>', $start)->exists();
            abort_if($conflict, 409, 'Choose a time that does not overlap another boost.');
            DB::table('boost_orders')->where('id', $grant->id)->update(['starts_at' => $start, 'ends_at' => $ends, 'updated_at' => $now]);

            return response()->json([
                'id' => $grant->public_id, 'state' => $start->gt($now) ? 'scheduled' : 'active',
                'starts_at' => $start->toIso8601String(), 'ends_at' => $ends->toIso8601String(),
            ]);
        }, 3);
    }
}
