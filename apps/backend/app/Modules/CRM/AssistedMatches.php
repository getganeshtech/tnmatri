<?php

namespace App\Modules\CRM;

use App\Models\User;
use App\Modules\Search\ProfileDiscovery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AssistedMatches
{
    public function show(Request $request, ProfileDiscovery $discovery): JsonResponse
    {
        $user = $request->user();
        $lead = Lead::where('user_id', $user->id)->where('brand_id', $user->brand_id)->first();
        $profiles = [];
        if ($lead?->consent_at && $user->profile?->status === 'approved') {
            $profiles = $discovery->visibleTo($user)->whereIn('profiles.id',
                DB::table('curated_profiles')->where('lead_id', $lead->id)->select('profile_id'))
                ->latest('profiles.id')->limit(30)->get()->map($discovery->card(...));
        }

        return response()->json([
            'status' => $lead?->status, 'consented' => filled($lead?->consent_at), 'data' => $profiles,
        ])->header('Cache-Control', 'no-store');
    }

    public function requestAssistance(Request $request): JsonResponse
    {
        $request->validate(['consent' => ['required', 'accepted']]);
        $user = $request->user();
        abort_unless($user->profile?->status === 'approved', 403, 'Your profile needs approval before you can request assisted matchmaking.');

        $lead = DB::transaction(function () use ($user) {
            User::query()->lockForUpdate()->findOrFail($user->id);
            $lead = Lead::where('brand_id', $user->brand_id)->where('user_id', $user->id)->lockForUpdate()->first();
            if (! $lead) {
                return Lead::create([
                    'public_id' => Str::ulid()->toString(), 'user_id' => $user->id, 'brand_id' => $user->brand_id,
                    'status' => 'new', 'consent_at' => now(),
                ]);
            }
            if (! $lead->consent_at) {
                $lead->update(['assigned_to' => null, 'status' => 'new', 'consent_at' => now()]);
            }

            return $lead;
        }, 3);

        return response()->json(['status' => $lead->status], $lead->wasRecentlyCreated ? 201 : 200);
    }

    public function withdraw(Request $request): Response
    {
        $user = $request->user();
        DB::transaction(function () use ($user) {
            User::query()->lockForUpdate()->findOrFail($user->id);
            Lead::where('brand_id', $user->brand_id)->where('user_id', $user->id)
                ->whereNotNull('consent_at')->update(['consent_at' => null, 'status' => 'withdrawn', 'assigned_to' => null]);
        }, 3);

        return response()->noContent();
    }
}
