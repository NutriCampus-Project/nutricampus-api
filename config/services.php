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

    'vision_ia' => [
        'provider' => env('VISION_IA_PROVIDER', 'auto'),
    ],

    'gemini' => [
        'api_key' => env('GEMINI_API_KEY'),
        'model' => env('GEMINI_MODEL', 'gemini-3.5-flash-lite'),
    ],

    'groq' => [
        'api_key' => env('GROQ_API_KEY'),
        'model' => env('GROQ_MODEL', 'meta-llama/llama-4-scout-17b-16e-instruct'),
    ],

    'nutricampus' => [
        'encargado_code' => env('NUTRICAMPUS_ENCARGADO_CODE'),
        'campus_geofence_enabled' => filter_var(env('NUTRICAMPUS_CAMPUS_GEOFENCE_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
        'gps_extra_margin_m' => max(0, (int) env('NUTRICAMPUS_GPS_EXTRA_MARGIN_M', 0)),
        'guest_rate_limit_enabled' => filter_var(env('NUTRICAMPUS_GUEST_RATE_LIMIT', false), FILTER_VALIDATE_BOOLEAN),
    ],

];
