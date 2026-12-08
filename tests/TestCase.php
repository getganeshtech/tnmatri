<?php

namespace Tests;

use App\Models\User;
use App\Modules\Payment\Order;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

abstract class TestCase extends BaseTestCase
{
    protected function grantMembership(User $user): void
    {
        $order = Order::create([
            'public_id' => Str::ulid()->toString(),
            'brand_id' => $user->brand_id,
            'user_id' => $user->id,
            'client_id' => Str::uuid()->toString(),
            'kind' => 'membership',
            'product_slug' => 'gold',
            'product_version' => 1,
            'product_name' => 'Gold',
            'amount_minor' => 199900,
            'currency' => 'INR',
            'duration_hours' => 720,
            'contact_credits' => 75,
            'boost_credits' => 3,
            'method' => 'offline',
            'status' => 'paid',
            'paid_at' => now(),
        ]);

        $startsAt = CarbonImmutable::now();
        DB::table('subscriptions')->insert([
            'order_id' => $order->id,
            'user_id' => $user->id,
            'starts_at' => $startsAt,
            'ends_at' => $startsAt->addHours(720),
            'contact_remaining' => 75,
            'boost_remaining' => 3,
            'created_at' => $startsAt,
            'updated_at' => $startsAt,
        ]);
    }
}
