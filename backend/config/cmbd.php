<?php

return [
    'frontend_url' => rtrim(env('FRONTEND_URL', 'http://localhost:3000'), '/'),
    'locales' => ['en', 'bn', 'zh-CN', 'zh-TW'],
    'media_disk' => env('MEDIA_DISK', 'public'),
    'private_disk' => env('PRIVATE_DISK', 'local'),
    'trusted_proxies' => array_filter(explode(',', (string) env('TRUSTED_PROXIES', ''))),
    'internal_api_key' => env('INTERNAL_API_KEY'),
    // On Vercel: opens the first-run page at /api/v1/setup, and refuses uploads that the container could not keep.
    'web_setup' => (bool) env('WEB_SETUP', false),
    'setup_secret' => env('APP_SECRET'),
    'cron_secret' => env('CRON_SECRET'),
    'file_uploads' => (bool) env('FILE_UPLOADS', true),
    'require_admin_2fa' => (bool) env('REQUIRE_ADMIN_2FA', true),

    'payments' => [
        'sslcommerz' => [
            'live' => (bool) env('SSLCOMMERZ_LIVE', false),
            'store_id' => env('SSLCOMMERZ_STORE_ID'),
            'store_password' => env('SSLCOMMERZ_STORE_PASSWORD'),
        ],
        'bkash' => [
            'live' => (bool) env('BKASH_LIVE', false),
            'app_key' => env('BKASH_APP_KEY'),
            'app_secret' => env('BKASH_APP_SECRET'),
            'username' => env('BKASH_USERNAME'),
            'password' => env('BKASH_PASSWORD'),
        ],
        'stripe' => [
            'secret' => env('STRIPE_SECRET'),
            'webhook_secret' => env('STRIPE_WEBHOOK_SECRET'),
        ],
        'sandbox' => ['enabled' => (bool) env('SANDBOX_GATEWAY', false)],
    ],
];
