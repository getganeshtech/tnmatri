<?php

namespace App\Modules\Payment;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Order extends Model
{
    public function requestNumber(): string
    {
        return sprintf('TN-REQ-%08d', $this->getKey());
    }

    public static function searchRequest(\Illuminate\Database\Eloquent\Builder $query, string $search): void
    {
        if (preg_match('/\A(?:TN-REQ-)?([0-9]{8})\z/i', trim($search), $match)) {
            $query->whereKey((int) $match[1]);
        } else {
            $query->where('orders.public_id', $search);
        }
    }
    protected $fillable = [
        'public_id', 'brand_id', 'user_id', 'client_id', 'kind', 'product_slug', 'product_version', 'product_name',
        'amount_minor', 'currency', 'duration_hours', 'contact_credits', 'boost_credits', 'method', 'status', 'paid_at',
        'gateway_mode', 'gateway_order_id', 'gateway_phone',
    ];

    protected $hidden = ['id', 'user_id', 'brand_id', 'client_id', 'gateway_mode', 'gateway_order_id', 'gateway_phone'];

    protected $attributes = ['status' => 'pending'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    protected function casts(): array
    {
        return ['paid_at' => 'datetime', 'gateway_phone' => 'encrypted'];
    }
}
