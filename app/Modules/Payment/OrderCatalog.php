<?php

namespace App\Modules\Payment;

use App\Modules\Boost\BoostCatalog;
use App\Modules\Subscription\Plans;

class OrderCatalog
{
    public function snapshot(string $kind, string $slug, ?int $brandId = null): array
    {
        $brandId ??= request()->attributes->get(\App\Modules\Brand\Brand::class)?->id
            ?? \App\Modules\Brand\Brand::where('slug', config('matrimony.brand'))->where('active', true)->value('id');
        $products = $kind === 'boost' ? BoostCatalog::packages($brandId) : Plans::catalog($brandId);
        $product = collect($products)->firstWhere('slug', $slug);
        abort_unless($product && $product['amount_minor'] > 0 && ($product['available'] ?? true), 404);

        return [
            'kind' => $kind, 'product_slug' => $product['slug'], 'product_version' => 1,
            'product_name' => $product['name'], 'amount_minor' => $product['amount_minor'],
            'currency' => 'INR', 'duration_hours' => $product['duration_hours'],
            'contact_credits' => $product['contact_credits'] ?? 0, 'boost_credits' => $product['boost_credits'] ?? 0,
        ];
    }
}
