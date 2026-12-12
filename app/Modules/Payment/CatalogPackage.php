<?php

namespace App\Modules\Payment;

use Illuminate\Database\Eloquent\Model;

class CatalogPackage extends Model
{
    protected $fillable = ['brand_id', 'kind', 'slug', 'name', 'amount_minor', 'duration_hours', 'contact_credits', 'boost_credits', 'description', 'available'];

    protected $casts = ['available' => 'boolean', 'amount_minor' => 'integer', 'duration_hours' => 'integer', 'contact_credits' => 'integer', 'boost_credits' => 'integer'];

    public static function merge(array $defaults, ?int $brandId, string $kind): array
    {
        return collect([...$defaults, ...self::extra($brandId, $kind)])->keyBy('slug')
            ->reject(fn (array $row) => $row['archived_at'] ?? false)->values()->all();
    }

    public static function extra(?int $brandId, string $kind): array
    {
        if ($brandId === null) {
            return [];
        }

        return self::where('brand_id', $brandId)->where('kind', $kind)->orderBy('id')->get()->map(function (self $row) use ($kind): array {
            return $row->only(['slug', 'name', 'amount_minor', 'duration_hours', 'available', 'archived_at'])
                + $row->only($kind === 'boost' ? ['description'] : ['contact_credits', 'boost_credits']);
        })->all();
    }
}
