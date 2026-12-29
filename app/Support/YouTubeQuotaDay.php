<?php

declare(strict_types=1);

namespace App\Support;

use Carbon\CarbonImmutable;

/**
 * Google resets a project's YouTube Data API quota at midnight Pacific Time.
 *
 * @see https://developers.google.com/youtube/v3/determine_quota_cost
 */
final class YouTubeQuotaDay
{
    private const string TIMEZONE = 'America/Los_Angeles';

    public static function date(): string
    {
        return CarbonImmutable::now(self::TIMEZONE)->toDateString();
    }

    public static function startsAt(): CarbonImmutable
    {
        return CarbonImmutable::now(self::TIMEZONE)->startOfDay()->utc();
    }

    public static function resetsAt(): CarbonImmutable
    {
        return CarbonImmutable::now(self::TIMEZONE)->addDay()->startOfDay()->utc();
    }
}
