<?php

$webOrigins = [
    'tamizhan' => env('MATRIMONY_TAMIZHAN_WEB_ORIGIN'),
    'indianmatrimony' => env('MATRIMONY_INDIANMATRIMONY_WEB_ORIGIN'),
];

return [
    'brand' => env('MATRIMONY_BRAND', 'tamizhan'),
    'api_url' => env('MATRIMONY_API_URL', rtrim((string) env('APP_URL', 'http://127.0.0.1:8000'), '/').'/api/v1'),
    'token_minutes' => 480,
    'minimum_age' => 21,
    'pdf_chromium' => env('MATRIMONY_PDF_CHROMIUM'),
    'porutham_ollama_model' => env('MATRIMONY_PORUTHAM_OLLAMA_MODEL'),
    'sms' => [
        'driver' => env('SMS_DRIVER', env('APP_ENV') === 'local' ? 'log' : 'disabled'),
        'key' => env('PING4SMS_API_KEY'),
        'sender' => env('PING4SMS_SENDER_ID'),
        'route' => env('PING4SMS_ROUTE'),
        'template_id' => env('PING4SMS_TEMPLATE_ID'),
        'message' => env('PING4SMS_OTP_MESSAGE'),
    ],
    'offline_transfer' => [
        'tamizhan' => env('MATRIMONY_OFFLINE_TAMIZHAN'),
        'indianmatrimony' => env('MATRIMONY_OFFLINE_INDIANMATRIMONY'),
    ],
    'web_origins' => $webOrigins,
    'cashfree' => [
        'tamizhan' => [
            'mode' => env('MATRIMONY_TAMIZHAN_CASHFREE_MODE', 'sandbox'),
            'id' => env('MATRIMONY_TAMIZHAN_CASHFREE_ID'),
            'secret' => env('MATRIMONY_TAMIZHAN_CASHFREE_SECRET'),
            'return' => $webOrigins['tamizhan'],
            'notify' => env('MATRIMONY_TAMIZHAN_API_ORIGIN'),
        ],
        'indianmatrimony' => [
            'mode' => env('MATRIMONY_INDIANMATRIMONY_CASHFREE_MODE', 'sandbox'),
            'id' => env('MATRIMONY_INDIANMATRIMONY_CASHFREE_ID'),
            'secret' => env('MATRIMONY_INDIANMATRIMONY_CASHFREE_SECRET'),
            'return' => $webOrigins['indianmatrimony'],
            'notify' => env('MATRIMONY_INDIANMATRIMONY_API_ORIGIN'),
        ],
    ],
    'dummy_password' => '$2y$12$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi',
];
