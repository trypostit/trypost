<?php

declare(strict_types=1);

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

    'linkedin' => [
        'client_id' => env('LINKEDIN_CLIENT_ID'),
        'client_secret' => env('LINKEDIN_CLIENT_SECRET'),
        'redirect' => env('LINKEDIN_CLIENT_REDIRECT'),
    ],

    'linkedin-openid' => [
        'client_id' => env('LINKEDIN_CLIENT_ID'),
        'client_secret' => env('LINKEDIN_CLIENT_SECRET'),
        'redirect' => env('LINKEDIN_CLIENT_REDIRECT'),
    ],

    // A LinkedIn app of its own for company pages. LinkedIn lets the Community
    // Management API be the only product on an app, so it cannot share one with
    // "Sign In with LinkedIn using OpenID Connect". Leave it unset to connect
    // pages through the app above.
    'linkedin-page' => [
        'client_id' => env('LINKEDIN_PAGE_CLIENT_ID'),
        'client_secret' => env('LINKEDIN_PAGE_CLIENT_SECRET'),
        'redirect' => env('LINKEDIN_PAGE_CLIENT_REDIRECT'),
    ],

    'x' => [
        'client_id' => env('X_CLIENT_ID'),
        'client_secret' => env('X_CLIENT_SECRET'),
        'redirect' => env('X_CLIENT_REDIRECT'),
    ],

    'tiktok' => [
        'client_id' => env('TIKTOK_CLIENT_ID'),
        'client_secret' => env('TIKTOK_CLIENT_SECRET'),
        'redirect' => env('TIKTOK_CLIENT_REDIRECT'),
    ],

    // Google OAuth (used for YouTube)
    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_CLIENT_REDIRECT'),
    ],

    // Google OAuth (used for login/signup)
    'google-auth' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_AUTH_CALLBACK'),
    ],

    // GitHub OAuth (used for login/signup)
    'github' => [
        'client_id' => env('GITHUB_CLIENT_ID'),
        'client_secret' => env('GITHUB_CLIENT_SECRET'),
        'redirect' => env('GITHUB_AUTH_CALLBACK'),
    ],

    // Facebook Pages
    'facebook' => [
        'client_id' => env('FACEBOOK_CLIENT_ID'),
        'client_secret' => env('FACEBOOK_CLIENT_SECRET'),
        'redirect' => env('FACEBOOK_CLIENT_REDIRECT'),
    ],

    // Instagram
    'instagram' => [
        'client_id' => env('INSTAGRAM_CLIENT_ID'),
        'client_secret' => env('INSTAGRAM_CLIENT_SECRET'),
        'redirect' => env('INSTAGRAM_CLIENT_REDIRECT'),
    ],

    // Threads
    'threads' => [
        'client_id' => env('THREADS_CLIENT_ID'),
        'client_secret' => env('THREADS_CLIENT_SECRET'),
        'redirect' => env('THREADS_CLIENT_REDIRECT'),
    ],

    // Pinterest
    'pinterest' => [
        'client_id' => env('PINTEREST_CLIENT_ID'),
        'client_secret' => env('PINTEREST_CLIENT_SECRET'),
        'redirect' => env('PINTEREST_CLIENT_REDIRECT'),
    ],

    // Discord
    'discord' => [
        'client_id' => env('DISCORD_CLIENT_ID'),
        'client_secret' => env('DISCORD_CLIENT_SECRET'),
        'redirect' => env('DISCORD_CLIENT_REDIRECT'),
    ],

    // Google Business Profile — dedicated OAuth app, isolated from 'google'
    // (YouTube) so adding the sensitive business.manage scope never triggers
    // Google to re-review the YouTube app's already-verified scope set.
    'google-business' => [
        'client_id' => env('GOOGLE_BUSINESS_CLIENT_ID'),
        'client_secret' => env('GOOGLE_BUSINESS_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_BUSINESS_CLIENT_REDIRECT'),
    ],

    'gtm' => [
        'id' => env('GTM_ID'),
    ],

    'affonso' => [
        'id' => env('AFFONSO_ID'),
        'cookie_duration' => (int) env('AFFONSO_COOKIE_DURATION', 30),
        'api_key' => env('AFFONSO_API_KEY'),
    ],

    'posthog' => [
        'enabled' => (bool) env('POSTHOG_ENABLED', false),
        'api_key' => env('POSTHOG_API_KEY'),
        'host' => env('POSTHOG_HOST', 'https://us.i.posthog.com'),
    ],

    'giphy' => [
        'api_key' => env('GIPHY_API_KEY'),
    ],

    'unsplash' => [
        'access_key' => env('UNSPLASH_ACCESS_KEY'),
        'secret_key' => env('UNSPLASH_SECRET_KEY'),
    ],

    'google_media' => [
        'client_id' => env('GOOGLE_MEDIA_CLIENT_ID'),
        'client_secret' => env('GOOGLE_MEDIA_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_MEDIA_CLIENT_REDIRECT'),
        'api_key' => env('GOOGLE_MEDIA_API_KEY'),
        'app_id' => env('GOOGLE_MEDIA_APP_ID'),
    ],

    'canva' => [
        'client_id' => env('CANVA_CLIENT_ID'),
        'client_secret' => env('CANVA_CLIENT_SECRET'),
    ],

    'openai' => [
        'api_key' => env('OPENAI_API_KEY'),
    ],

    'gemini' => [
        'api_key' => env('GEMINI_API_KEY'),
    ],

    'bitly' => [
        'client_id' => env('BITLY_CLIENT_ID'),
        'client_secret' => env('BITLY_CLIENT_SECRET'),
        'redirect' => env('BITLY_CLIENT_REDIRECT'),
    ],
];
