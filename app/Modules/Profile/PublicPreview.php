<?php

namespace App\Modules\Profile;

use App\Modules\Brand\Brand;
use App\Modules\Matchmaking\BirthOptions;
use App\Modules\Search\ProfileDiscovery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class PublicPreview
{
    public const COMMUNITY_OPTIONS = [
        'agamudiyar' => 'Agamudayar',
        'brahmin' => 'Brahmin',
        'chettiar' => 'Chettiar',
        'devanga' => 'Devanga',
        'gounder' => 'Gounder',
        'isai_vellalar' => 'Isai Vellalar',
        'kallar' => 'Kallar',
        'konar' => 'Konar / Yadava',
        'kongu_vellalar' => 'Kongu Vellalar',
        'mudaliar' => 'Mudaliar',
        'naidu' => 'Naidu',
        'nadar' => 'Nadar',
        'paraiyar' => 'Paraiyar',
        'pillai' => 'Pillai',
        'reddiar' => 'Reddiar',
        'sc' => 'Scheduled Caste',
        'st' => 'Scheduled Tribe',
        'thevar' => 'Thevar / Maravar',
        'vanniyar' => 'Vanniyar',
        'vishwakarma' => 'Vishwakarma',
        'vellalar' => 'Vellalar',
        'other' => 'Other',
        'prefer_not_to_say' => 'Prefer not to say',
    ];

    public const FAMILY_OPTIONS = [
        'close_knit' => 'Close-knit family', 'traditional' => 'Traditional family', 'modern' => 'Modern family',
        'well_educated' => 'Well-educated family', 'professionals' => 'Professional family', 'business_family' => 'Business family',
        'middle_class' => 'Middle-class family', 'upper_middle_class' => 'Upper-middle-class family', 'other' => 'Other',
    ];

    public function detail(Request $request, string $code, ProfileDiscovery $discovery): JsonResponse
    {
        $brand = $request->attributes->get(Brand::class);
        $profile = $discovery->publicProfiles($brand->id, $request->user('sanctum'))
            ->with('previewPhoto')->byReference($code)->firstOrFail();
        $fields = [
            'name' => $profile->display_name,
            'profile_code' => $profile->profile_code,
            'photo' => $profile->previewPhoto?->public_id,
            'education' => $profile->education,
            'occupation' => $profile->occupation,
            'gender' => match ($profile->gender) {
                'man' => 'Man', 'woman' => 'Woman', 'nonbinary' => 'Non-binary', default => null,
            },
        ];

        if ($profile->public_community_enabled) {
            $community = $profile->answers[2]['community'] ?? null;
            $fields['community'] = filled($community) && $community !== 'prefer_not_to_say'
                ? (self::COMMUNITY_OPTIONS[$community] ?? null) : null;
        }

        if ($profile->public_details_enabled) {
            $answers = $profile->answers ?? [];
            $family = $answers[4]['family_summary'] ?? [];
            $choices = is_array($family) ? $family : explode(',', $family);
            $labels = [];
            foreach ($choices as $choice) {
                $label = is_string($choice) ? (self::FAMILY_OPTIONS[trim($choice)] ?? null) : null;
                if ($label !== null) {
                    $labels[] = $label;
                }
            }
            $fields += [
                'star' => BirthOptions::STARS[$answers[5]['nakshatra'] ?? -1] ?? null,
                'rasi' => BirthOptions::RASIS[$answers[5]['rasi'] ?? -1] ?? null,
                'family' => implode(', ', array_unique($labels)) ?: null,
            ];
        }

        return response()->json($fields)->header('Cache-Control', 'no-store');
    }

    public function preview(Request $request, ProfileDiscovery $discovery): JsonResponse
    {
        $city = $request->validate(['city' => ['nullable', 'string', 'max:80']])['city'] ?? null;
        $brand = $request->attributes->get(Brand::class);
        $viewer = $request->user('sanctum');
        $groups = $discovery->preview($brand->id, $city, $viewer?->brand_id === $brand->id ? $viewer : null);

        $payload = ['data' => $groups];
        if ($request->boolean('include_cities')) {
            $payload['cities'] = $discovery->publicProfiles($brand->id)
                ->whereNotNull('profiles.city')->whereRaw("TRIM(profiles.city) <> ''")
                ->selectRaw('MIN(TRIM(profiles.city)) AS name')
                ->groupByRaw('LOWER(TRIM(profiles.city))')->orderBy('name')->pluck('name');
        }

        return response()->json($payload)->header('Cache-Control', 'no-store');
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
