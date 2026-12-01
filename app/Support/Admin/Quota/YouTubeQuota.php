<?php

declare(strict_types=1);

namespace App\Support\Admin\Quota;

use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/** One YouTube quota as the admin shows it, from a quota the reader stored. */
final class YouTubeQuota
{
    private const string METRIC_PREFIX = 'youtube.googleapis.com/';

    private const string DAILY_LIMIT_MARKER = 'PerDay';

    private const array LABELS = [
        'default' => 'API units',
        'video_insert' => 'Video uploads',
        'search_list' => 'Searches',
    ];

    /**
     * @param  array{metric: string, usage: int, limits: list<array{name: string, value: int}>}  $quota
     * @return array{key: string, label: string, usage: int, daily_limit: ?int}
     */
    public static function present(array $quota): array
    {
        $key = Str::after((string) data_get($quota, 'metric'), self::METRIC_PREFIX);

        return [
            'key' => $key,
            'label' => data_get(self::LABELS, $key, Str::headline($key)),
            'usage' => (int) data_get($quota, 'usage'),
            'daily_limit' => self::dailyLimit(collect(data_get($quota, 'limits', []))),
        ];
    }

    /**
     * The limit named per day, else the highest one.
     *
     * @param  Collection<int, array{name: string, value: int}>  $limits
     */
    private static function dailyLimit(Collection $limits): ?int
    {
        $daily = $limits->first(fn (array $limit): bool => Str::contains((string) data_get($limit, 'name'), self::DAILY_LIMIT_MARKER));

        if (filled($daily)) {
            return (int) data_get($daily, 'value');
        }

        return $limits->max('value');
    }
}
