<?php

namespace App\Modules\Boost;

use Illuminate\Http\JsonResponse;

class BoostCatalog
{
    public function index(): JsonResponse
    {
        return response()->json([
            'currency' => 'INR',
            'packages' => self::packages(),
        ]);
    }

    public static function packages(): array
    {
        return [
            ['slug' => 'instant', 'name' => 'Instant Boost', 'amount_minor' => 9900, 'duration_hours' => 24, 'description' => 'Featured placement for 24 hours'],
            ['slug' => 'super', 'name' => 'Super Boost', 'amount_minor' => 24900, 'duration_hours' => 72, 'description' => 'Priority visibility for 3 days'],
            ['slug' => 'weekly', 'name' => 'Weekly Spotlight', 'amount_minor' => 49900, 'duration_hours' => 168, 'description' => 'Featured profile for 7 days'],
            ['slug' => 'vip', 'name' => 'VIP Spotlight', 'amount_minor' => 149900, 'duration_hours' => 720, 'description' => 'Premium placement for 30 days'],
        ];
    }
}
