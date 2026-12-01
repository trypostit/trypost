<?php

declare(strict_types=1);

use Illuminate\Support\Str;

return [

    /*
    |--------------------------------------------------------------------------
    | Who gets in
    |--------------------------------------------------------------------------
    |
    | Comma-separated emails who may open /admin and Horizon. Empty closes
    | both to everyone.
    |
    */

    'emails' => Str::of((string) env('ADMIN_EMAILS'))
        ->lower()
        ->explode(',')
        ->map(fn (string $email): string => Str::trim($email))
        ->filter()
        ->values()
        ->all(),

    /*
    |--------------------------------------------------------------------------
    | Quotas
    |--------------------------------------------------------------------------
    |
    | The YouTube credentials are a base64 service account JSON with only the
    | Monitoring Viewer role.
    |
    */

    'quotas' => [
        'youtube' => [
            'enabled' => (bool) env('YOUTUBE_QUOTA_MONITORING_ENABLED', false),
            'project_id' => env('YOUTUBE_QUOTA_GCP_PROJECT_ID'),
            'credentials' => env('YOUTUBE_QUOTA_GCP_CREDENTIALS'),
            'timezone' => 'America/Los_Angeles',
        ],
        'x' => [
            'enabled' => (bool) env('X_USAGE_MONITORING_ENABLED', false),
            'bearer_token' => env('X_BEARER_TOKEN'),
        ],
    ],

];
