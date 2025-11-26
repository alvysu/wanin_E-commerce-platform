<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

'payment_gateway' => [
        // 金流商基本資訊
        'merchant_id' => env('PAYMENT_MERCHANT_ID', 1),
        
        // API 網址
        'api_url' => env('PAYMENT_API_URL', 'http://neil.xincity.xyz:9999'),
        
        // 加密金鑰
        'hash_key' => env('PAYMENT_HASH_KEY', '2b4c051dda8f865c'),
        'hash_iv' => env('PAYMENT_HASH_IV', 'f9c3af537db0d470'),
        
        // 付款結果通知網址（return_url）
        'return_url' => env('PAYMENT_RETURN_URL', env('APP_URL', 'http://localhost:8000') . '/api/payment/webhook'),
        
        // 支付頁面逾時設定（分鐘）
        'payment_timeout' => env('PAYMENT_TIMEOUT', 30),
    ],

];
