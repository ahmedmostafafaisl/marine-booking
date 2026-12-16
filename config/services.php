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

    'sms' => [
        'driver' => env('SMS_DRIVER', 'taqnyat'),
    ],

    'taqnyat' => [
        'api_key' => env('TAQNYAT_API_KEY'),
        'sender' => env('TAQNYAT_SENDER', 'MarineBooking'),
        'base_url' => env('TAQNYAT_BASE_URL', 'https://api.taqnyat.sa/v1'),
    ],

    'fcm' => [
        'driver' => env('FCM_DRIVER', 'log'),
        'project_id' => env('FCM_PROJECT_ID'),
        // The Firebase service-account key (Project settings > Service accounts > Generate new private key): a path to the JSON file on the server, outside the repository
        // (or the JSON itself in FCM_CREDENTIALS_JSON). With it the access token is made and renewed by itself (App\Services\Fcm\FcmAccessToken), and FCM_PROJECT_ID may be left out.
        'credentials' => env('FCM_CREDENTIALS'),
        'credentials_json' => env('FCM_CREDENTIALS_JSON'),
        // Only without a key: a short-lived token that has to be renewed by hand.
        'access_token' => env('FCM_ACCESS_TOKEN'),
    ],
];
