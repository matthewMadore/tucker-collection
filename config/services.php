<?php

declare(strict_types=1);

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

    /*
     * The chat's AI step (config/chat.php). Empty: no AI, the chat offers
     * the store instead.
     */
    'anthropic' => [
        'key' => env('ANTHROPIC_API_KEY', ''),
    ],

    'stripe' => [
        /*
         * Publishable key (pk_test_... / pk_live_...) for the card form in the
         * browser. Safe to expose; the secret key below is not.
         */
        'key' => env('STRIPE_KEY'),
        /*
         * Secret key (sk_test_... / sk_live_...). When empty, the app uses the
         * fake payment gateway, so local development works without Stripe.
         */
        'secret' => env('STRIPE_SECRET'),
        // From the Stripe dashboard's webhook endpoint, or `stripe listen` locally.
        'webhook_secret' => env('STRIPE_WEBHOOK_SECRET'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
