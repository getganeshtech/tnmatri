<?php

namespace App\Modules\Profile;

use App\Modules\Brand\Brand;
use App\Modules\Search\ProfileDiscovery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class PublicPreview
{
    public function preview(Request $request, ProfileDiscovery $discovery): JsonResponse
    {
        $city = $request->validate(['city' => ['nullable', 'string', 'max:80']])['city'] ?? null;
        $brand = $request->attributes->get(Brand::class);
        $groups = $discovery->preview($brand->id, $city);

        return response()->json(['data' => $groups])->header('Cache-Control', 'no-store');
    }

    public function photo(Request $request, string $photo): Response
    {
        $brand = $request->attributes->get(Brand::class);
        $record = Photo::query()->where('brand_id', $brand->id)->where('public_id', $photo)
            ->where('visibility', 'members')->where('status', 'approved')->firstOrFail();
        $discovered = DB::table('profiles')
            ->where('brand_id', $brand->id)->where('status', 'approved')->where('discoverable', true)
            ->where('user_id', $record->user_id)->exists();
        abort_unless($discovered, 404);

        return response($record->bytes(), 200, [
            'Content-Type' => 'image/jpeg', 'Cache-Control' => 'public, max-age=300', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
