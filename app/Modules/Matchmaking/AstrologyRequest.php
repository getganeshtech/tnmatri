<?php

namespace App\Modules\Matchmaking;

use App\Modules\Brand\Brand;
use App\Modules\Payment\Order;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AstrologyRequest extends Model
{
    protected $fillable = ['order_id', 'birth_details', 'report'];
    protected $casts = ['birth_details' => 'encrypted:array', 'report' => 'encrypted'];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public static function package(Brand $brand): array
    {
        abort_unless($brand->astrology_fee_minor >= 100, 404, 'Astrology requests are not available yet.');

        return ['kind' => 'astrology', 'product_slug' => 'birth-chart', 'product_version' => 1, 'product_name' => 'Astrology report',
            'amount_minor' => $brand->astrology_fee_minor, 'currency' => 'INR', 'duration_hours' => 0];
    }
}
