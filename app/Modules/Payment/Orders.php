<?php

namespace App\Modules\Payment;

use App\Models\User;
use App\Modules\Brand\Brand;
use App\Modules\Subscription\Entitlements;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class Orders
{
    public const UPI_APPS = ['gpay' => 'Google Pay', 'phonepe' => 'PhonePe', 'paytm' => 'Paytm', 'other' => 'Other'];

    public function index(Request $request, Entitlements $entitlements, CashfreeGateway $gateway): JsonResponse
    {
        $user = $request->user();
        $brand = $request->attributes->get(Brand::class);
        $subscription = $entitlements->membership($user->id);

        return response()->json([
            'transfer_instructions' => $this->instructions($brand),
            'phonepe_qr_enabled' => $this->hasPhonePeQr($brand),
            'astrology_requests' => \App\Modules\Matchmaking\AstrologyRequest::whereHas('order', fn ($query) => $query->where('brand_id', $brand->id)->where('user_id', $user->id))
                ->with('order')->latest('id')->limit(20)->get()->map(fn ($item) => [
                    'reference' => $item->order->requestNumber(), 'status' => $item->order->status, 'report' => $item->order->status === 'paid' ? $item->report : null,
                ]),
            'can_order' => $user->profile?->status === 'approved',
            'cashfree_enabled' => $gateway->configured($brand),
            'orders' => Order::query()->where('orders.user_id', $user->id)->where('orders.brand_id', $brand->id)
                ->leftJoin('subscriptions as term', 'term.order_id', '=', 'orders.id')
                ->leftJoin('boost_orders as boost', 'boost.order_id', '=', 'orders.id')
                ->select('orders.*')->selectRaw('COALESCE(term.ends_at, boost.ends_at) as package_expires_at')
                ->latest('orders.id')->limit(100)->get(),
            'membership' => $subscription ? [
                'name' => $subscription->product_name,
                'amount_minor' => $subscription->amount_minor,
                'starts_at' => $subscription->starts_at,
                'ends_at' => $subscription->ends_at,
                'contact_remaining' => $subscription->contact_remaining,
                'boost_remaining' => $subscription->boost_remaining,
            ] : null,
        ])->header('Cache-Control', 'no-store');
    }

    public function offline(Request $request, OrderCatalog $catalog): JsonResponse
    {
        return $this->recordOffline($request, $catalog, false);
    }

    public function upi(Request $request, OrderCatalog $catalog): JsonResponse
    {
        return $this->recordOffline($request, $catalog, true);
    }

    private function recordOffline(Request $request, OrderCatalog $catalog, bool $upi): JsonResponse
    {
        $user = $request->user();
        $brand = $request->attributes->get(Brand::class);
        abort_unless($user->profile?->status === 'approved', 403);
        abort_unless($upi ? $this->hasPhonePeQr($brand) : $this->instructions($brand), 503, 'This payment method is unavailable.');

        $data = $request->validate([
            'kind' => ['required', Rule::in($upi ? ['membership', 'boost', 'astrology'] : ['membership', 'boost'])],
            'product' => ['required', 'string', 'max:40'],
            'client_id' => ['required', 'uuid'],
            'reference' => ['required', 'string', 'min:6', 'max:80', 'regex:/\A[A-Za-z0-9 .\/-]+\z/'],
        ] + ($upi ? [
            'upi_app' => ['required', Rule::in(array_keys(self::UPI_APPS))],
            'transaction_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.now('Asia/Kolkata')->toDateString()],
            'receipt' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
        ] : []) + ($upi && $request->input('kind') === 'astrology' ? [
            'birth_date' => ['required', 'date_format:Y-m-d', 'before:today'],
            'birth_time' => ['required', 'date_format:H:i'],
            'birth_place' => ['required', 'string', 'max:120'],
        ] : []));
        $astrology = $data['kind'] === 'astrology';
        abort_if($astrology && $data['product'] !== 'birth-chart', 404);
        $product = $astrology ? \App\Modules\Matchmaking\AstrologyRequest::package($brand) : $catalog->snapshot($data['kind'], $data['product'], $brand->id);
        $normalized = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $data['reference']));
        abort_if(strlen($normalized) < 6, 422, 'Enter a valid transaction reference.');
        $digest = hash_hmac('sha256', $normalized, config('app.key'));

        $disk = Storage::disk('local');
        $receipt = $upi ? $data['receipt']->storeAs('payment-receipts', Str::ulid().'.'.$data['receipt']->extension(), [
            'disk' => 'local', 'visibility' => 'private',
        ]) : null;
        abort_if($upi && ! $receipt, 503, 'The screenshot could not be saved.');
        $created = false;

        try {
            [$order, $created] = DB::transaction(function () use ($user, $brand, $data, $product, $digest, $receipt) {
                User::query()->lockForUpdate()->findOrFail($user->id);
                $clientId = strtolower($data['client_id']);
                $existing = Order::query()->where('user_id', $user->id)->where('client_id', $clientId)->first();
                if ($existing) {
                    $sameReference = DB::table('payments')->where('order_id', $existing->id)->where('reference_digest', $digest)->exists();
                    abort_unless($existing->method === 'offline' && $existing->kind === $data['kind'] && $existing->product_slug === $product['product_slug'] && $sameReference, 409);

                    return [$existing, false];
                }

                $order = Order::create([
                    'public_id' => Str::ulid()->toString(), 'brand_id' => $brand->id, 'user_id' => $user->id, 'client_id' => $clientId,
                    'method' => 'offline',
                ] + $product);
                DB::table('payments')->insert([
                    'order_id' => $order->id, 'reference' => Crypt::encryptString($data['reference']), 'reference_digest' => $digest,
                    'upi_app' => $data['upi_app'] ?? null, 'transaction_date' => $data['transaction_date'] ?? null,
                    'receipt_path' => $receipt,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                if ($order->kind === 'astrology') {
                    \App\Modules\Matchmaking\AstrologyRequest::create(['order_id' => $order->id, 'birth_details' => array_intersect_key($data, array_flip(['birth_date', 'birth_time', 'birth_place']))]);
                }
                if ($receipt) {
                    $mail = app(\App\Modules\Notification\SiteEmails::class);
                    $summary = "Payment details were received for {$order->product_name}, order {$order->public_id}, for ₹".number_format($order->amount_minor / 100, 2).'.';
                    $mail->member($user->id, 'Payment details received', $summary.' Finance will review your payment. Please don’t pay again while the order is pending.', 'View my orders', '/billing');
                    $mail->staff($brand->id, ['finance'], 'UPI payment awaiting review · '.$order->public_id, $summary.' Verify the payment against the merchant account.', 'Open offline payments', '/admin/offline-orders');
                    $mail->staff($brand->id, ['brand_admin'], 'UPI payment awaiting review · '.$order->public_id, $summary.' The order is awaiting finance review.', 'View order', '/admin/order-ledger?tableSearch='.$order->public_id);
                }

                return [$order, true];
            }, 3);
        } catch (UniqueConstraintViolationException) {
            abort(409, 'That transaction reference cannot be submitted. Contact support if you need help.');
        } finally {
            if ($receipt && ! $created) {
                $disk->delete($receipt);
            }
        }

        return response()->json($order, $created ? 201 : 200)->header('Cache-Control', 'no-store');
    }

    private function instructions(Brand $brand): ?string
    {
        $instructions = config('matrimony.offline_transfer.'.$brand->slug);

        return filled($instructions) ? $instructions : null;
    }

    private function hasPhonePeQr(Brand $brand): bool
    {
        return $brand->slug === 'tamizhan' && config('matrimony.phonepe_qr_enabled') === true
            && is_file(public_path('payments/tamizhan-upi.png'));
    }
}
