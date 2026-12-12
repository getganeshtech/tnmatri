<?php

namespace App\Services\Web;

use Illuminate\Support\Str;

class CityMap
{
    public static function entries(array $activeCities): array
    {
        $featured = [
            'Chennai' => [365, 80, 378, 74],
            'Coimbatore' => [106, 235, 40, 227],
            'Madurai' => [198, 326, 211, 320],
            'Tiruchirappalli' => [248, 254, 261, 247],
            'Salem' => [211, 184, 224, 177],
            'Tirunelveli' => [162, 411, 175, 405],
        ];
        $coordinates = array_change_key_case(config('matrimony-map'), CASE_LOWER);
        $aliases = [
            'chengalpet' => 'chengalpattu', 'kancheepuram' => 'kanchipuram',
            'pondicherry' => 'puducherry', 'tiruvallur' => 'thiruvallur',
            'tirupur' => 'tiruppur', 'tuticorin' => 'thoothukudi', 'viluppuram' => 'villupuram',
        ];

        return collect([...array_keys($featured), ...$activeCities])
            ->map(fn (string $city) => trim($city))
            ->filter()
            ->unique(fn (string $city) => mb_strtolower($city))
            ->map(function (string $city) use ($featured, $coordinates, $aliases): array {
                $key = mb_strtolower($city);
                $pin = $featured[$city] ?? null;
                if (! $pin && isset($coordinates[$aliases[$key] ?? $key])) {
                    [$latitude, $longitude] = $coordinates[$aliases[$key] ?? $key];
                    // Convert city centres to approximate positions on the existing Tamil Nadu artwork.
                    $pin = [(int) round(78.68 * ($longitude - 77) + 110.70), (int) round(238.03 - 76.61 * ($latitude - 11))];
                }
                $href = preg_match('/^[a-z]+(?: [a-z]+)*$/iD', $city) && $key !== 'by city'
                    ? '/matrimony/'.Str::slug($city)
                    : '/matrimony/by-city?'.http_build_query(['name' => $city], '', '&', PHP_QUERY_RFC3986);

                return ['name' => $city, 'pin' => $pin, 'href' => $href];
            })->values()->all();
    }
}
