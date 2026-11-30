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

    /*
    |--------------------------------------------------------------------------
    | Men Baytak integrations — all keys come from .env
    |--------------------------------------------------------------------------
    */

    'google_maps' => [
        'server_key' => env('GOOGLE_MAPS_SERVER_KEY'),
        'android_key' => env('GOOGLE_MAPS_ANDROID_KEY'),
        'ios_key' => env('GOOGLE_MAPS_IOS_KEY'),
        'web_key' => env('GOOGLE_MAPS_WEB_KEY'),
        'geocode_cache_days' => (int) env('GEOCODE_CACHE_DAYS', 90),
    ],

    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
    ],

    'apple' => [
        'client_id' => env('APPLE_CLIENT_ID'),
        'team_id' => env('APPLE_TEAM_ID'),
        'key_id' => env('APPLE_KEY_ID'),
        'private_key_path' => env('APPLE_PRIVATE_KEY_PATH'),
    ],

    'firebase' => [
        'project_id' => env('FIREBASE_PROJECT_ID'),
        'credentials' => env('FIREBASE_CREDENTIALS'),
    ],

    'twilio' => [
        'sid' => env('TWILIO_SID'),
        'token' => env('TWILIO_AUTH_TOKEN'),
        'from' => env('TWILIO_FROM'),
        'verify_service_sid' => env('TWILIO_VERIFY_SERVICE_SID'),
        'proxy_service_sid' => env('MASKED_CALL_PROXY_SERVICE_SID'),
    ],

    'whatsapp' => [
        'phone_number_id' => env('WHATSAPP_PHONE_NUMBER_ID'),
        'access_token' => env('WHATSAPP_ACCESS_TOKEN'),
        'business_account_id' => env('WHATSAPP_BUSINESS_ACCOUNT_ID'),
        'otp_template' => env('WHATSAPP_OTP_TEMPLATE', 'otp_code'),
        'webhook_verify_token' => env('WHATSAPP_WEBHOOK_VERIFY_TOKEN'),
    ],

    'sumsub' => [
        'app_token' => env('SUMSUB_APP_TOKEN'),
        'secret_key' => env('SUMSUB_SECRET_KEY'),
        'webhook_secret' => env('SUMSUB_WEBHOOK_SECRET'),
        'level_name' => env('SUMSUB_LEVEL_NAME', 'basic-kyc-level'),
    ],

    'veriff' => [
        'api_key' => env('VERIFF_API_KEY'),
        'shared_secret' => env('VERIFF_SHARED_SECRET'),
    ],

    'whish' => [
        'env' => env('WHISH_ENV', 'sandbox'),
        'base_url' => env('WHISH_BASE_URL'),
        'channel' => env('WHISH_CHANNEL'),
        'secret' => env('WHISH_SECRET'),
        'website_url' => env('WHISH_WEBSITE_URL'),
        'checkout_path' => env('WHISH_CHECKOUT_PATH', '/payment/whish'),
        'status_path' => env('WHISH_STATUS_PATH', '/payment/collect/status'),
    ],

    'card_gateway' => [
        'driver' => env('CARD_GATEWAY', 'areeba'),
        'merchant_id' => env('CARD_GATEWAY_MERCHANT_ID'),
        'api_key' => env('CARD_GATEWAY_API_KEY'),
        'api_secret' => env('CARD_GATEWAY_API_SECRET'),
        'webhook_secret' => env('CARD_GATEWAY_WEBHOOK_SECRET'),
    ],

];
