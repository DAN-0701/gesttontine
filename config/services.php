<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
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

    'payment' => [
        'default_gateway' => env('PAYMENT_DEFAULT_GATEWAY', 'fedapay'),
    ],

    'fedapay' => [
        'secret_key' => env('FEDAPAY_SECRET_KEY'),
        'public_key' => env('FEDAPAY_PUBLIC_KEY'),
        'webhook_secret' => env('FEDAPAY_WEBHOOK_SECRET'),
        'environment' => env('FEDAPAY_ENVIRONMENT', 'sandbox'),
        'base_url' => env('FEDAPAY_BASE_URL'),
        'currency' => env('FEDAPAY_CURRENCY', 'XOF'),
        'allow_simulation' => (bool) env(
            'FEDAPAY_ALLOW_SIMULATION',
            in_array(env('APP_ENV', 'production'), ['local', 'testing'], true)
        ),
    ],

    'cinetpay' => [
        'apikey' => env('CINETPAY_API_KEY'),
        'site_id' => env('CINETPAY_SITE_ID'),
        'secret_key' => env('CINETPAY_SECRET_KEY'),
        'base_url' => env('CINETPAY_BASE_URL', 'https://api-checkout.cinetpay.com/v2'),
        'currency' => env('CINETPAY_CURRENCY', 'XOF'),
        // Le simulateur local ne doit jamais être accessible en production.
        // Il reste actif en local/testing, ou si explicitement autorisé.
        'allow_simulation' => (bool) env(
            'CINETPAY_ALLOW_SIMULATION',
            in_array(env('APP_ENV', 'production'), ['local', 'testing'], true)
        ),
    ],

];
