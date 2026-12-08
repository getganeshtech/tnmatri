<?php

namespace App\Modules\Authentication;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class SmsVerification
{
    public function send(string $mobile, #[\SensitiveParameter] string $code, string $challenge): void
    {
        $config = config('matrimony.sms');
        if ($config['driver'] === 'log' && app()->environment('local', 'testing')) {
            Log::info('Local registration SMS code', ['challenge' => $challenge, 'code' => $code]);

            return;
        }

        abort_unless(
            $config['driver'] === 'ping4sms' && filled($config['key']) && filled($config['sender'])
                && filled($config['template_id']) && substr_count((string) $config['message'], '{code}') === 1,
            503,
            'SMS verification is temporarily unavailable.'
        );

        $number = ltrim($mobile, '+');
        $message = str_replace('{code}', $code, $config['message']);
        $http = Http::acceptJson()->withoutRedirecting()->connectTimeout(2)->timeout(5);
        $usesAccountRoute = filled($config['route'] ?? null);

        try {
            if ($usesAccountRoute) {
                $response = $http->get('https://site.ping4sms.com/api/smsapi', [
                    'key' => $config['key'],
                    'route' => $config['route'],
                    'sender' => $config['sender'],
                    'number' => preg_replace('/\A91(?=[0-9]{10}\z)/', '', $number),
                    'sms' => $message,
                    'templateid' => $config['template_id'],
                ]);
            } else {
                $response = $http->post('https://api.ping4sms.com/v3/send', [
                    'api_key' => $config['key'],
                    'sender_id' => $config['sender'],
                    'number' => $number,
                    'message' => $message,
                    'template_id' => $config['template_id'],
                ]);
            }
        } catch (ConnectionException) {
            abort(503, 'SMS verification is temporarily unavailable.');
        }

        // The account endpoint returns a numeric message ID or a short numeric error code.
        $accepted = $usesAccountRoute
            ? is_int($response->json()) && $response->json() >= 200
            : $response->json('status') === 'success';
        abort_unless($response->successful() && $accepted, 503, 'SMS verification is temporarily unavailable.');
    }
}
