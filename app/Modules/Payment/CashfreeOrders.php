<?php

namespace App\Modules\Payment;

use App\Models\User;
use App\Modules\Brand\Brand;
use App\Modules\Subscription\Entitlements;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class CashfreeOrders
{
    public function __construct(private CashfreeGateway $gateway, private Entitlements $entitlements) {}

    public function checkout(Request $request, OrderCatalog $catalog): JsonResponse
    {
        $user = $request->user();
        $brand = $request->attributes->get(Brand::class);
        abort_unless($user->profile?->status === 'approved', 403);
        $mode = $this->gateway->mode($brand);
        $input = $request->validate([
            'kind' => ['required', Rule::in(['membership', 'boost'])],
            'product' => ['required', 'string', 'max:40'],
            'client_id' => ['required', 'uuid'],
            'phone' => ['required', 'string', 'regex:/\A[6-9][0-9]{9}\z/'],
        ]);

        $order = DB::transaction(function () use ($user, $brand, $input, $mode, $catalog) {
            User::query()->lockForUpdate()->findOrFail($user->id);
            $key = strtolower($input['client_id']);
            $existing = Order::query()->where('user_id', $user->id)->where('client_id', $key)->first();
            if ($existing) {
                abort_unless($existing->method === 'cashfree' && $existing->gateway_mode === $mode
                    && $existing->kind === $input['kind'] && $existing->product_slug === $input['product']
                    && ($existing->gateway_phone === null || $existing->gateway_phone === $input['phone']), 409);

                return $existing;
            }

            return Order::create([
                'public_id' => Str::ulid()->toString(), 'brand_id' => $brand->id, 'user_id' => $user->id, 'client_id' => $key,
                'method' => 'cashfree', 'gateway_mode' => $mode, 'gateway_phone' => $input['phone'],
            ] + $catalog->snapshot($input['kind'], $input['product'], $brand->id));
        }, 3);

        if ($order->status === 'paid') {
            return $this->response($order);
        }

        $remote = $order->gateway_order_id ? $this->gateway->result($brand, $order) : $this->gateway->create($brand, $order);
        $order = $this->apply($order, $remote);

        return $this->response($order, $remote);
    }

    public function confirm(Request $request, string $order): JsonResponse
    {
        $user = $request->user();
        $brand = $request->attributes->get(Brand::class);
        $local = Order::query()->where('public_id', $order)->where('brand_id', $brand->id)
            ->where('user_id', $user->id)->where('method', 'cashfree')->firstOrFail();
        if ($local->status !== 'paid') {
            $local = $this->apply($local, $this->gateway->result($brand, $local));
        }

        return $this->response($local);
    }

    public function webhook(Request $request, string $brand): Response
    {
        $scope = Brand::query()->where('slug', $brand)->where('active', true)->firstOrFail();
        abort_unless($this->gateway->signatureValid(
            $scope, (string) $request->header('x-webhook-timestamp'), $request->getContent(), (string) $request->header('x-webhook-signature')
        ), 403);
        if ($request->input('type') !== 'PAYMENT_SUCCESS_WEBHOOK' || $request->input('data.payment.payment_status') !== 'SUCCESS') {
            return response()->noContent();
        }
        $publicId = $request->input('data.order.order_id');
        $paymentId = $request->input('data.payment.cf_payment_id');
        abort_unless(is_string($publicId) && Str::isUlid($publicId) && (is_string($paymentId) || is_int($paymentId)) && filled((string) $paymentId), 422);
        $order = Order::query()->where('brand_id', $scope->id)->where('public_id', $publicId)->where('method', 'cashfree')->first();
        if (! $order) {
            return response()->noContent();
        }
        abort_unless($order->gateway_mode === $this->gateway->mode($scope), 409);
        $event = hash('sha256', $order->id.':'.$paymentId);
        if (DB::table('webhook_events')->where('event_digest', $event)->exists()) {
            return response()->noContent();
        }

        $remote = $this->gateway->result($scope, $order);
        abort_unless(($remote['order_status'] ?? null) === 'PAID', 503, 'The provider has not confirmed settlement yet.');
        $this->apply($order, $remote, $event);

        return response()->noContent();
    }

    private function apply(Order $order, array $remote, ?string $event = null): Order
    {
        return DB::transaction(function () use ($order, $remote, $event) {
            User::query()->lockForUpdate()->findOrFail($order->user_id);
            $local = Order::query()->lockForUpdate()->findOrFail($order->id);
            abort_if($local->gateway_order_id !== null && $local->gateway_order_id !== (string) $remote['cf_order_id'], 502);
            $local->fill(['gateway_order_id' => (string) $remote['cf_order_id'], 'gateway_phone' => null]);
            if (in_array($local->status, ['pending', 'expired'], true) && ($remote['order_status'] ?? null) === 'PAID') {
                $local->fill(['status' => 'paid', 'paid_at' => now()]);
                $local->save();
                $this->entitlements->grant($local);
            } else {
                if ($local->status === 'pending' && in_array($remote['order_status'] ?? null, ['EXPIRED', 'TERMINATED'], true)) {
                    $local->status = 'expired';
                }
                $local->save();
            }
            if ($event && ! DB::table('webhook_events')->where('event_digest', $event)->exists()) {
                DB::table('webhook_events')->insert([
                    'order_id' => $local->id, 'provider' => 'cashfree', 'event_digest' => $event, 'processed_at' => now(),
                ]);
            }

            return $local;
        }, 3);
    }

    private function response(Order $order, array $remote = []): JsonResponse
    {
        $session = ($remote['order_status'] ?? null) === 'ACTIVE' ? ($remote['payment_session_id'] ?? null) : null;

        return response()->json([
            'id' => $order->public_id, 'status' => $order->status, 'mode' => $order->gateway_mode, 'payment_session_id' => $session,
        ])->header('Cache-Control', 'no-store');
    }
}
