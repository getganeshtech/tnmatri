<?php

namespace App\Modules\Profile;

use App\Models\User;
use App\Modules\Brand\Brand;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SearchListings
{
    public function index(Request $request): JsonResponse
    {
        $profiles = $this->eligible($request)->orderBy('profile_code')->pluck('profile_code');

        return response()->json(['profiles' => $profiles])->header('Cache-Control', 'no-store');
    }

    public function show(Request $request, string $code): JsonResponse
    {
        $profile = $this->eligible($request)->where('profile_code', $code)->firstOrFail(['profile_code', 'city']);
        $online = $profile->user?->last_active_at?->gt(now()->subMinutes(5)) ?? false;

        return response()->json(['profile_code' => $profile->profile_code, 'city' => $profile->city, 'online' => $online])->header('Cache-Control', 'no-store');
    }

    public function update(Request $request): JsonResponse
    {
        $enabled = (bool) $request->validate(['enabled' => ['required', 'boolean']])['enabled'];
        $user = $request->user();
        DB::transaction(function () use ($user, $enabled): void {
            User::query()->lockForUpdate()->findOrFail($user->id);
            $profile = $user->profile()->lockForUpdate()->firstOrFail();
            abort_if($enabled && ($profile->status !== 'approved' || ! $profile->discoverable), 409,
                'Enable member discovery before publishing a search listing.');
            if ($enabled !== ($profile->search_listing_opted_in_at !== null)) {
                $profile->forceFill(['search_listing_opted_in_at' => $enabled ? now() : null])->save();
            }
        }, 3);

        return response()->json(['enabled' => $enabled])->header('Cache-Control', 'no-store');
    }

    public function updatePublicDetails(Request $request): JsonResponse
    {
        $input = $request->validate(['enabled' => ['required', 'boolean'], 'share_community' => ['sometimes', 'required', 'boolean']]);
        $enabled = (bool) $input['enabled'];
        $settings = ['public_details_enabled' => $enabled];
        if (array_key_exists('share_community', $input)) {
            $settings['public_community_enabled'] = (bool) $input['share_community'];
        }
        $user = $request->user();
        DB::transaction(function () use ($user, $settings): void {
            User::query()->lockForUpdate()->findOrFail($user->id);
            $profile = $user->profile()->lockForUpdate()->firstOrFail();
            abort_if(in_array(true, $settings, true) && ($profile->status !== 'approved' || ! $profile->discoverable), 409,
                'Enable discovery on your approved profile before sharing public details.');
            $profile->forceFill($settings)->save();
        }, 3);

        return response()->json(['enabled' => $enabled])->header('Cache-Control', 'no-store');
    }

    private function eligible(Request $request): Builder
    {
        $brand = $request->attributes->get(Brand::class);

        return Profile::query()->where('brand_id', $brand->id)->where('status', 'approved')
            ->where('discoverable', true)->whereNotNull('search_listing_opted_in_at')->whereNotNull('profile_code');
    }
}
