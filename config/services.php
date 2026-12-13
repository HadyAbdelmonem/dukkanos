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

    /*
    |------------------------------------------------------------------
    | HTTPS-API mail (Phase 19, F19.4, P19-ADR-02)
    |------------------------------------------------------------------
    |
    | Render's free tier blocks outbound SMTP, so production mail
    | (invitations, resends, password resets) goes through a
    | provider HTTPS API: MAIL_MAILER=dukkan-api,
    | MAIL_API_PROVIDER=resend|postmark, MAIL_API_KEY=<key>,
    | MAIL_FROM_ADDRESS on a domain the provider has verified.
    | MAIL_API_ENDPOINT overrides the provider URL (rarely needed).
    | With MAIL_MAILER=log nothing is sent and the app says so.
    |
    */
    'mail_api' => [
        'provider' => env('MAIL_API_PROVIDER', 'resend'),
        'key' => env('MAIL_API_KEY', env('RESEND_API_KEY', env('POSTMARK_API_KEY'))),
        'endpoint' => env('MAIL_API_ENDPOINT'),
        'timeout' => (int) env('MAIL_API_TIMEOUT', 15),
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

];
