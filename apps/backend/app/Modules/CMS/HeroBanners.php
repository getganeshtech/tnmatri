<?php

namespace App\Modules\CMS;

use App\Modules\Brand\Brand;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class HeroBanners
{
    public function index(Request $request): JsonResponse
    {
        $banners = $this->active($request)->orderBy('position')->orderBy('id')->get()
            ->map(fn (HeroBanner $banner) => [
                'id' => $banner->public_id,
                'title' => $banner->title,
                'description' => $banner->description,
                'preset' => $banner->preset,
                'has_image' => $banner->image_path !== null,
            ]);

        return response()->json(['data' => $banners]);
    }

    public function image(Request $request, string $banner): StreamedResponse
    {
        $record = $this->active($request)->where('public_id', $banner)->firstOrFail();
        $path = $record->image_path;
        $disk = Storage::disk('local');
        abort_unless($path && str_starts_with($path, 'hero-banners/'.$record->brand_id.'/') && $disk->exists($path), 404);
        $type = $disk->mimeType($path);
        abort_unless(in_array($type, ['image/jpeg', 'image/png', 'image/webp'], true), 404);

        return $disk->response($path, headers: [
            'Content-Type' => $type, 'Cache-Control' => 'no-store', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function active(Request $request): Builder
    {
        return HeroBanner::query()->where('brand_id', $request->attributes->get(Brand::class)->id)->where('active', true);
    }
}
