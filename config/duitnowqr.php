<?php

// config for ZarulIzham/DuitNowQR
return [
    'url' => env('DUITNOW_QR_URL', 'https://amgatewayuat.ambg.com.my'),
    'client_id' => env('DUITNOW_QR_CLIENT_ID'),
    'client_secret' => env('DUITNOW_QR_CLIENT_SECRET'),
    'token_expiry' => env('DUITNOW_QR_TOKEN_EXPIRY', 3600),
    'channel_token' => env('DUITNOW_QR_CHANNEL_TOKEN'),
    'prefix_id' => env('DUITNOW_QR_PREFIX_ID'),
    'colour_type' => env('DUITNOW_QR_COLOUR_TYPE', 1),
    'qr_id' => env('DUITNOW_QR_QR_ID'),
    'api_key' => env('DUITNOW_QR_API_KEY'),
    'api_secret' => env('DUITNOW_QR_API_SECRET'),
    'version' => env('DUITNOW_QR_VERSION', 1),
    'store_qr_code' => env('DUITNOW_QR_STORE_QR_CODE', true),
    'dashboard' => [
        'path' => env('DUITNOW_QR_DASHBOARD_PATH', 'duitnow-qr/dashboard'),
        'middleware' => ['web'],
    ],
    'callback_url' => env('DUITNOW_QR_CALLBACK_URL'),

    // Extra credential sets for DuitNowQR::profile('name'). Each one needs its own client_id,
    // client_secret, channel_token, prefix_id, qr_id, api_key and api_secret.
    'profiles' => [],
];
