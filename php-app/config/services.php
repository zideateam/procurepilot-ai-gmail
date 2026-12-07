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

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    // This is an internal Laravel-to-FastAPI boundary. Values belong only in
    // server environment variables; never expose them to browser code.
    'ai_analysis' => [
        'driver' => env('AI_ANALYSIS_DRIVER', 'fake'),
        'base_url' => env('AI_SERVICE_BASE_URL'),
        'service_key' => env('AI_SERVICE_API_KEY'),
        'timeout_seconds' => (int) env('AI_SERVICE_TIMEOUT_SECONDS', 15),
        'retry_times' => (int) env('AI_SERVICE_RETRY_TIMES', 2),
    ],

    'openai' => [
        'fake' => env('OPENAI_FAKE', false),
    ],

];
