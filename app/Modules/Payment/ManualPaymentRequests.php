<?php

namespace App\Modules\Payment;

use App\Filament\StaffUser;
use App\Models\User;
use App\Modules\Brand\Brand;
use App\Modules\Subscription\Entitlements;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ManualPaymentRequests
{
    public const METHODS = ['boost' => 'manual_boost', 'membership' => 'manual_membership'];

    public const MODES = ['upi' => 'UPI', 'bank_transfer' => 'Bank transfer', 'cash' => 'Cash', 'cheque' => 'Cheque'];

    public function boost(Request $request, OrderCatalog $catalog): JsonResponse
    {
        return $this->store($request, $catalog, 'boost');
    }

    public function membership(Request $request, OrderCatalog $catalog): JsonResponse
    {
        return $this->store($request, $catalog, 'membership');
    }

    private function store(Request $request, OrderCatalog $catalog, string $kind): JsonResponse
    {
        $data = $request->validate(['product' => ['required', 'string', 'max:40']]);
        $user = $request->user();
        $product = $catalog->snapshot($kind, $data['product'], $user->brand_id);
        $method = self::METHODS[$kind];
        [$order, $created] = DB::transaction(function () use ($product, $method, $user): array {
            $member = User::query()->lockForUpdate()->findOrFail($user->id);
            abort_unless($member->profile?->status === 'approved', 403, 'An approved profile is required.');
            $pending = Order::query()->where('brand_id', $member->brand_id)->where('user_id', $member->id)
                ->where('method', $method)->where('product_slug', $product['product_slug'])->where('status', 'pending')->first();
            if ($pending) {
                return [$pending, false];
            }

            return [Order::create([
                'public_id' => Str::ulid()->toString(), 'client_id' => Str::uuid()->toString(),
                'brand_id' => $member->brand_id, 'user_id' => $member->id, 'method' => $method,
            ] + $product), true];
        }, 3);

        return response()->json($order, $created ? 201 : 200)->header('Cache-Control', 'no-store');
    }

    public function activate(StaffUser $staff, int $orderId, array $input, Entitlements $entitlements): void
    {
        $details = Validator::make($input, [
            'reference' => ['required', 'string', 'max:80'],
            'payment_mode' => ['required', Rule::in(array_keys(self::MODES))],
            'transaction_number' => ['required', 'string', 'max:80', 'regex:/\A[A-Za-z0-9 .\/-]+\z/'],
            'transaction_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.now('Asia/Kolkata')->toDateString()],
        ])->validate();
        $transaction = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $details['transaction_number']));
        if ($transaction === '') {
            throw ValidationException::withMessages(['transaction_number' => 'Enter a transaction or receipt number.']);
        }
        $digest = hash_hmac('sha256', $transaction, config('app.key'));

        try {
            DB::transaction(function () use ($staff, $orderId, $details, $digest, $entitlements): void {
                $actor = StaffUser::query()->lockForUpdate()->find($staff->id);
                abort_unless($actor?->allows('brand_admin', 'finance')
                    && Brand::query()->whereKey($actor->brand_id)->where('active', true)->exists(), 403);
                $query = Order::query()->where('brand_id', $actor->brand_id)->whereIn('method', self::METHODS);
                $member = User::query()->lockForUpdate()->findOrFail((clone $query)->findOrFail($orderId)->user_id);
                $order = $query->lockForUpdate()->findOrFail($orderId);
                if ($order->status === 'paid') {
                    return;
                }
                abort_unless($order->status === 'pending', 409);
                if ($member->profile?->status !== 'approved') {
                    throw ValidationException::withMessages(['reference' => 'The profile must be approved before activation.']);
                }
                $start = now()->toImmutable();
                if ($order->kind === 'boost') {
                    if (! $member->profile->discoverable) {
                        throw ValidationException::withMessages(['reference' => 'The profile must be discoverable before boost activation.']);
                    }
                    if (DB::table('boost_orders')->where('user_id', $member->id)
                        ->where('starts_at', '<', $start->addHours($order->duration_hours))->where('ends_at', '>', $start)->exists()) {
                        throw ValidationException::withMessages(['reference' => 'This package overlaps an active or scheduled boost.']);
                    }
                }
                DB::table('payments')->insert([
                    'order_id' => $order->id, 'reference' => Crypt::encryptString($details['reference']),
                    'reference_digest' => $digest, 'payment_mode' => $details['payment_mode'],
                    'transaction_number' => Crypt::encryptString($details['transaction_number']),
                    'transaction_date' => $details['transaction_date'], 'reviewer_id' => $actor->id,
                    'reviewed_at' => $start, 'created_at' => $start, 'updated_at' => $start,
                ]);
                $order->update(['status' => 'paid', 'paid_at' => $start]);
                $entitlements->grant($order, $start);
                DB::table('audit_logs')->insert([
                    'brand_id' => $actor->brand_id, 'staff_user_id' => $actor->id, 'subject_public_id' => $order->public_id,
                    'action' => 'manual-'.$order->kind.'.activated', 'created_at' => $start,
                ]);
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['transaction_number' => 'That transaction number has already been recorded.']);
        }
    }
}
