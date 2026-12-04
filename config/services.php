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

    // HC HR keeps contract salaries encrypted under its own key (its SALARY_ENCRYPTION_KEY, or its APP_KEY when that
    // is unset). With the same key here, the staff register takes each salary from HR; without it, salaries stay
    // as entered here and everything else still comes from HR (finance request of 2026-12-02).
    'hr' => [
        // HR's (and HC Hub's) salary key; the Hub's own name for it is taken too (2026-12-04).
        'salary_key' => env('HR_SALARY_ENCRYPTION_KEY', env('SALARY_ENCRYPTION_KEY')),
        'salary_cipher' => env('HR_SALARY_ENCRYPTION_CIPHER', env('SALARY_ENCRYPTION_CIPHER', 'AES-256-CBC')),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
