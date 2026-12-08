<?php

namespace App\Modules\Payment;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Order extends Model
{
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
