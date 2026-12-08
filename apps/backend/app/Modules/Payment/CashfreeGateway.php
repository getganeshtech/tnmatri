<?php

namespace App\Modules\Payment;

use App\Modules\Brand\Brand;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

class CashfreeGateway
{
    public function configured(Brand $brand): bool
    {
        $config = $this->settings($brand);

        return filled($config['id'] ?? null) && filled($config['secret'] ?? null)
            && in_array($config['mode'] ?? null, ['sandbox', 'production'], true)
            && ($config['mode'] === 'production') === app()->isProduction()
            && str_starts_with($config['return'] ?? '', 'https://')
            && str_starts_with($config['notify'] ?? '', 'https://');
    }

    public function mode(Brand $brand): string
    {
        abort_unless($this->configured($brand), 503, 'Online payments are unavailable for this brand.');

        return $this->settings($brand)['mode'];
    }

    public function create(Brand $brand, Order $order): array
    {
        $config = $this->settings($brand);
        try {
            $response = $this->client($brand, $order)->withHeader('x-idempotency-key', $order->client_id)->post('orders', [
                'order_id' => $order->public_id,
                'order_amount' => $order->amount_minor / 100,
                'order_currency' => $order->currency,
                'customer_details' => [
                    'customer_id' => 'member_'.substr(hash_hmac('sha256', $brand->id.':'.$order->user_id, config('app.key')), 0, 32),
                    'customer_phone' => $order->gateway_phone,
                ],
                'order_meta' => [
                    'return_url' => rtrim($config['return'], '/').'/billing?cashfree_order={order_id}',
                    'notify_url' => rtrim($config['notify'], '/').'/api/v1/payments/cashfree/'.$brand->slug,
                ],
            ]);
        } catch (ConnectionException) {
            abort(503, 'The payment provider is temporarily unavailable.');
        }

        if ($response->status() === 409) {
            return $this->result($brand, $order);
        }

        return $this->payload($response, $order);
    }

    public function result(Brand $brand, Order $order): array
    {
        try {
            $response = $this->client($brand, $order)->get('orders/'.$order->public_id);
        } catch (ConnectionException) {
            abort(503, 'The payment provider is temporarily unavailable.');
        }

        return $this->payload($response, $order);
    }

    public function signatureValid(Brand $brand, string $timestamp, string $raw, string $signature): bool
    {
        if (! $this->configured($brand) || ! preg_match('/\A[0-9]{13}\z/', $timestamp) || $signature === '') {
            return false;
        }
        $expected = base64_encode(hash_hmac('sha256', $timestamp.$raw, $this->settings($brand)['secret'], true));

        return hash_equals($expected, $signature);
    }

    private function client(Brand $brand, Order $order): PendingRequest
    {
        $mode = $this->mode($brand);
        abort_unless($order->gateway_mode === $mode, 409, 'This order belongs to a different payment environment.');
        $config = $this->settings($brand);

        return Http::baseUrl($mode === 'sandbox' ? 'https://sandbox.cashfree.com/pg/' : 'https://api.cashfree.com/pg/')
            ->acceptJson()->timeout(8)->connectTimeout(3)->withoutRedirecting()->withHeaders([
                'x-api-version' => '2025-01-01',
                'x-client-id' => $config['id'],
                'x-client-secret' => $config['secret'],
            ]);
    }

    private function payload(Response $response, Order $order): array
    {
        abort_unless($response->successful(), 503, 'The payment provider did not confirm this order.');
        $data = $response->json();
        $amount = $data['order_amount'] ?? null;
        $amountMinor = is_numeric($amount) && preg_match('/\A[0-9]{1,8}(?:\.[0-9]{1,2})?\z/', (string) $amount)
            ? (int) round((float) $amount * 100) : -1;
        $providerId = $data['cf_order_id'] ?? null;
        abort_unless(
            ($data['order_id'] ?? null) === $order->public_id
                && ($data['order_currency'] ?? null) === $order->currency && $amountMinor === (int) $order->amount_minor
                && (is_string($providerId) || is_int($providerId)) && filled((string) $providerId)
                && ($order->gateway_order_id === null || $order->gateway_order_id === (string) $providerId),
            502,
            'The payment provider returned an order with inconsistent details.'
        );

        return $data;
    }

    private function settings(Brand $brand): array
    {
        return config('matrimony.cashfree.'.$brand->slug, []);
    }
}
