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

    // Repair Access's own Stripe account, used when shops buy websites and apps.
    'platform_stripe' => [
        'secret' => env('RA_PLATFORM_STRIPE_SECRET'),
        'webhook_secret' => env('RA_PLATFORM_STRIPE_WEBHOOK_SECRET'),
    ],

    // Soft Access office CRM: "My Business Services" portal. Left blank, the page is hidden and the till is unaffected.
    'crm' => [
        'url' => env('RA_CRM_URL'),
        'installation' => env('RA_CRM_INSTALLATION'),
        'secret' => env('RA_CRM_SECRET'),
        'timeout' => (int) env('RA_CRM_TIMEOUT', 6),
    ],

];
