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

    'google_maps' => [
        'embed_key' => env('GOOGLE_MAPS_EMBED_API_KEY'),
        'browser_key' => env('GOOGLE_MAPS_BROWSER_API_KEY'),
    ],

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

    'billplz' => [
        'sandbox' => filter_var(env('BILLPLZ_SANDBOX', true), FILTER_VALIDATE_BOOLEAN),
        'api_key' => env('BILLPLZ_API_KEY', ''),
        'collection_id' => env('BILLPLZ_COLLECTION_ID', ''),
        'x_signature_key' => env('BILLPLZ_X_SIGNATURE_KEY', ''),
        'https_host' => env('BILLPLZ_HTTPS_HOST', 'orphanage-management.test'),
        'callback_url' => env('BILLPLZ_CALLBACK_URL'),
        'redirect_url' => env('BILLPLZ_REDIRECT_URL'),
        'welfare_callback_url' => env('BILLPLZ_WELFARE_CALLBACK_URL'),
        'welfare_redirect_url' => env('BILLPLZ_WELFARE_REDIRECT_URL'),
    ],

];
