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

    // Trip planner: Places API (New) and Routes API. Server-side only, never sent to the browser.
    'google_maps' => [
        'key' => env('GOOGLE_MAPS_KEY'),
        // Maps in the browser (Maps JavaScript API): a separate key, restricted to the app's web address. Public by design.
        'browser_key' => env('GOOGLE_MAPS_BROWSER_KEY'),
        'map_id' => env('GOOGLE_MAPS_MAP_ID'),
    ],

    // Alerts on the phone (web push). Make the pair once: php artisan tinker --execute="dump(Minishlink\\WebPush\\VAPID::createVapidKeys())".
    // The public key goes to the browser; changing the pair cuts off every phone until it is turned on again.
    'webpush' => [
        'public_key' => env('VAPID_PUBLIC_KEY'),
        'private_key' => env('VAPID_PRIVATE_KEY'),
    ],

    // MOVO AI (Claude). Without a key the AI page explains how to add one and calls nobody.
    'anthropic' => [
        'key' => env('ANTHROPIC_API_KEY'),
        'model' => env('MOVO_AI_MODEL', 'claude-opus-5-5'),
        'monthly_tokens' => (int) env('MOVO_AI_MONTHLY_TOKENS', 2000000),   // per organisation
    ],

];
