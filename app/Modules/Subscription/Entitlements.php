<?php

namespace App\Modules\Subscription;

use App\Modules\Notification\Inbox;
use App\Modules\Payment\Order;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use stdClass;

class Entitlements
{
    public function membership(int $memberId, bool $forUpdate = false): ?stdClass
    {
        $query = DB::table('subscriptions')->join('orders', 'orders.id', '=', 'subscriptions.order_id')
            ->where('subscriptions.user_id', $memberId)->where('orders.status', 'paid')
            ->where('subscriptions.starts_at', '<=', now())->where('subscriptions.ends_at', '>', now())
            ->latest('subscriptions.id');

        if ($forUpdate) {
            $query->lockForUpdate();
        }

        return $query->first(['subscriptions.*', 'orders.product_name', 'orders.amount_minor']);
    }

    public function grant(Order $order, ?CarbonImmutable $boostStart = null): void
    {
        \App\Modules\Payment\Invoice::issue($order);
        app(Inbox::class)->record($order->user_id, 'payment_verified', $order->public_id);
        if ($order->kind === 'astrology') {
            app(\App\Modules\Notification\SiteEmails::class)->approved($order);

            return;
        }
        if ($order->kind === 'boost') {
            DB::table('boost_orders')->insert([
                'public_id' => Str::ulid()->toString(), 'order_id' => $order->id, 'user_id' => $order->user_id,
                'duration_hours' => $order->duration_hours, 'created_at' => now(), 'updated_at' => now(),
            ] + ($boostStart ? ['starts_at' => $boostStart, 'ends_at' => $boostStart->addHours($order->duration_hours)] : []));

            app(\App\Modules\Notification\SiteEmails::class)->approved($order);

            return;
        }

        $now = now()->toImmutable();
        $current = $this->membership($order->user_id, forUpdate: true);
        $upgrade = $current && $order->amount_minor > $current->amount_minor;
        $expiryBase = $upgrade ? CarbonImmutable::parse($current->ends_at) : $now;
        DB::table('subscriptions')->where('user_id', $order->user_id)->where('ends_at', '>', $now)
            ->update(['ends_at' => $now, 'updated_at' => $now]);
        DB::table('subscriptions')->insert([
            'order_id' => $order->id, 'user_id' => $order->user_id,
            'starts_at' => $now, 'ends_at' => $expiryBase->addHours($order->duration_hours),
            'contact_remaining' => $order->contact_credits + ($upgrade ? $current->contact_remaining : 0),
            'boost_remaining' => $order->boost_credits + ($upgrade ? $current->boost_remaining : 0),
            'created_at' => $now, 'updated_at' => $now,
        ]);
        app(\App\Modules\Notification\SiteEmails::class)->approved($order);
    }
}
