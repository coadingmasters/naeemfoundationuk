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

    // GoCardless Direct Debit for regular (recurring) gifts on the UK site.
    //   mode: 'off' (default - PayPal only), 'preview' (only a browser that opened
    //   /donate/payment?gc=preview sees it, for testing) or 'on' (all UK donors).
    'gocardless' => [
        'mode' => env('GOCARDLESS_MODE', 'off'),
        'environment' => env('GOCARDLESS_ENVIRONMENT', 'sandbox'), // 'live' or 'sandbox'
        'token' => env('GOCARDLESS_TOKEN'),
        'webhook_secret' => env('GOCARDLESS_WEBHOOK_SECRET'),
    ],

    // Jamia Binoria's student sponsorship API — feeds the "Sponsor an Orphan"
    // cards (see App\Services\SponsorStudents).
    'sponsor_api' => [
        'url' => env('SPONSOR_API_URL', 'https://binoria.org/eNazimOnline'),
        'key' => env('SPONSOR_API_KEY'),
    ],

];
