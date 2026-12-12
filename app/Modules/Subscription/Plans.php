<?php

namespace App\Modules\Subscription;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use App\Modules\Brand\Brand;
use App\Modules\Payment\CatalogPackage;

class Plans
{
    public function index(Request $request): JsonResponse
    {
        return response()->json(['currency' => 'INR', 'plans' => self::catalog($request->attributes->get(Brand::class)->id)]);
    }

    public static function catalog(?int $brandId = null): array
    {
        return CatalogPackage::merge([
            ['slug' => 'free', 'name' => 'Free', 'amount_minor' => 0, 'duration_hours' => null, 'contact_credits' => 0, 'boost_credits' => 0],
            ['slug' => 'silver', 'name' => 'Silver', 'amount_minor' => 99900, 'duration_hours' => 2160, 'contact_credits' => 25, 'boost_credits' => 0],
            ['slug' => 'gold', 'name' => 'Gold', 'amount_minor' => 199900, 'duration_hours' => 4320, 'contact_credits' => 75, 'boost_credits' => 3],
            ['slug' => 'platinum', 'name' => 'Platinum', 'amount_minor' => 349900, 'duration_hours' => 8760, 'contact_credits' => 150, 'boost_credits' => 10],
            ['slug' => 'elite', 'name' => 'Elite', 'amount_minor' => 999900, 'duration_hours' => 4320, 'contact_credits' => null, 'boost_credits' => 0, 'available' => false],
        ], $brandId, 'membership');
    }
}
