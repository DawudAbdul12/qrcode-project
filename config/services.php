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

    'nalo' => [
        'ussd_user_id' => env('NALO_USSD_USER_ID'),
    ],

    'reverse_geocoding' => [
        'enabled' => env('REVERSE_GEOCODING_ENABLED', true),
        'url' => env('REVERSE_GEOCODING_URL', 'https://nominatim.openstreetmap.org/reverse'),
        'user_agent' => env('REVERSE_GEOCODING_USER_AGENT', env('APP_NAME', 'Laravel').'/1.0 ('.env('APP_URL', 'http://localhost').')'),
    ],

];
