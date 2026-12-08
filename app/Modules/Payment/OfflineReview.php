<?php

namespace App\Modules\Payment;

use App\Filament\StaffUser;
use App\Models\User;
use App\Modules\Brand\Brand;
use App\Modules\Notification\Inbox;
use App\Modules\Subscription\Entitlements;
use Illuminate\Support\Facades\DB;

class OfflineReview
{
    public function decide(StaffUser $staff, int $orderId, string $decision, Entitlements $entitlements): void
    {
        abort_unless(in_array($decision, ['paid', 'rejected'], true), 422);
        DB::transaction(function () use ($staff, $orderId, $decision, $entitlements) {
            $actor = StaffUser::query()->where('active', true)->where('role', 'finance')->lockForUpdate()->find($staff->id);
            abort_unless($actor && Brand::query()->whereKey($actor->brand_id)->where('active', true)->exists(), 403);

            $order = Order::query()->where('brand_id', $actor->brand_id)->where('method', 'offline')->findOrFail($orderId);
            User::query()->where('brand_id', $actor->brand_id)->lockForUpdate()->findOrFail($order->user_id);
            $order = Order::query()->lockForUpdate()->findOrFail($order->id);
            if ($order->status === $decision) {
                return;
            }
            abort_unless($order->status === 'pending', 409, 'This payment has already been reviewed.');

            $payment = DB::table('payments')->where('order_id', $order->id);
            abort_unless($payment->exists(), 409);
            $order->update(['status' => $decision, 'paid_at' => $decision === 'paid' ? now() : null]);
            $payment->update(['reviewer_id' => $actor->id, 'reviewed_at' => now(), 'updated_at' => now()]);
            if ($decision === 'paid') {
                $entitlements->grant($order);
            } else {
                app(Inbox::class)->record($order->user_id, 'payment_rejected', $order->public_id);
            }
            DB::table('audit_logs')->insert([
                'brand_id' => $actor->brand_id, 'staff_user_id' => $actor->id, 'subject_public_id' => $order->public_id,
                'action' => 'offline-payment.'.$decision, 'created_at' => now(),
            ]);
        }, 3);
    }
}
