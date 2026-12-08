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
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class Orders
{
    public function index(Request $request, Entitlements $entitlements, CashfreeGateway $gateway): JsonResponse
    {
        $user = $request->user();
        $brand = $request->attributes->get(Brand::class);
        $subscription = $entitlements->membership($user->id);

        return response()->json([
            'transfer_instructions' => $this->instructions($brand),
            'can_order' => $user->profile?->status === 'approved',
            'cashfree_enabled' => $gateway->configured($brand),
            'orders' => Order::query()->where('user_id', $user->id)->where('brand_id', $brand->id)->latest('id')->limit(100)->get(),
            'membership' => $subscription ? [
                'name' => $subscription->product_name,
                'starts_at' => $subscription->starts_at,
                'ends_at' => $subscription->ends_at,
                'contact_remaining' => $subscription->contact_remaining,
                'boost_remaining' => $subscription->boost_remaining,
            ] : null,
        ])->header('Cache-Control', 'no-store');
    }

    public function offline(Request $request, OrderCatalog $catalog): JsonResponse
    {
        $user = $request->user();
        $brand = $request->attributes->get(Brand::class);
        abort_unless($user->profile?->status === 'approved', 403);
        abort_unless($this->instructions($brand), 503, 'Offline payments are unavailable for this brand.');

        $data = $request->validate([
            'kind' => ['required', Rule::in(['membership', 'boost'])],
            'product' => ['required', 'string', 'max:40'],
            'client_id' => ['required', 'uuid'],
            'reference' => ['required', 'string', 'min:6', 'max:80', 'regex:/\A[A-Za-z0-9 .\/-]+\z/'],
        ]);
        $product = $catalog->snapshot($data['kind'], $data['product']);
        $normalized = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $data['reference']));
        abort_if(strlen($normalized) < 6, 422, 'Enter a valid transaction reference.');
        $digest = hash_hmac('sha256', $normalized, config('app.key'));

        try {
            [$order, $created] = DB::transaction(function () use ($user, $brand, $data, $product, $digest) {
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
                    'created_at' => now(), 'updated_at' => now(),
                ]);

                return [$order, true];
            }, 3);
        } catch (UniqueConstraintViolationException) {
            abort(409, 'That transaction reference cannot be submitted. Contact support if you need help.');
        }

        return response()->json($order, $created ? 201 : 200)->header('Cache-Control', 'no-store');
    }

    private function instructions(Brand $brand): ?string
    {
        $instructions = config('matrimony.offline_transfer.'.$brand->slug);

        return filled($instructions) ? $instructions : null;
    }
}
