<?php

namespace App\Filament;

use App\Modules\Payment\Order;
use App\Modules\Payment\Orders;
use App\Modules\Payment\ManualPaymentRequests;
use App\Modules\Profile\Profile;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class ProfilePurchases
{
    public static function withMembership(Builder $query): Builder
    {
        $membership = DB::table('subscriptions as s')->join('orders as o', 'o.id', '=', 's.order_id')
            ->whereColumn('s.user_id', 'profiles.user_id')->whereColumn('o.user_id', 'profiles.user_id')
            ->whereColumn('o.brand_id', 'profiles.brand_id')->where('o.status', 'paid')
            ->orderByRaw('CASE WHEN s.starts_at <= ? AND s.ends_at > ? THEN 0 ELSE 1 END', [now(), now()])
            ->orderByDesc('s.id')->limit(1);

        return $query->addSelect([
            'membership_name' => (clone $membership)->select('o.product_name'),
            'membership_start' => (clone $membership)->select('s.starts_at'),
            'membership_expiry' => (clone $membership)->select('s.ends_at'),
            'membership_contacts' => (clone $membership)->select('s.contact_remaining'),
            'membership_boosts' => (clone $membership)->select('s.boost_remaining'),
        ]);
    }

    public static function status(?string $start, ?string $end): string
    {
        if (! $start || ! $end) {
            return 'Inactive';
        }

        $now = now();

        return match (true) {
            CarbonImmutable::parse($end)->lte($now) => 'Expired',
            CarbonImmutable::parse($start)->gt($now) => 'Scheduled',
            default => 'Active',
        };
    }

    public static function history(Profile $profile): Builder
    {
        return Order::query()->where('orders.brand_id', $profile->brand_id)->where('orders.user_id', $profile->user_id)
            ->leftJoin('subscriptions as s', 's.order_id', '=', 'orders.id')
            ->leftJoin('boost_orders as b', 'b.order_id', '=', 'orders.id')
            ->leftJoin('invoices as i', 'i.order_id', '=', 'orders.id')
            ->leftJoin('payments as p', 'p.order_id', '=', 'orders.id')
            ->select('orders.*', 'i.id as invoice_id', 'i.voided_at as invoice_voided_at', 'p.upi_app', 'p.payment_mode')
            ->selectRaw('COALESCE(s.starts_at, b.starts_at) as package_start, COALESCE(s.ends_at, b.ends_at) as package_expiry')
            ->latest('orders.id');
    }

    public static function paymentMethod(Order $order): string
    {
        return Orders::UPI_APPS[$order->upi_app ?? '']
            ?? ManualPaymentRequests::MODES[$order->payment_mode ?? '']
            ?? match ($order->method) {
                'cashfree' => 'Cashfree', 'offline' => 'Offline', default => str($order->method)->headline()->toString(),
            };
    }

    public static function date(?string $value): string
    {
        return $value ? CarbonImmutable::parse($value)->timezone('Asia/Kolkata')->format('d M Y, H:i') : '—';
    }
}
