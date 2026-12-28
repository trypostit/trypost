<?php

declare(strict_types=1);

namespace App\Support\Social;

use Carbon\CarbonInterface;
use Illuminate\Support\Arr;
use Illuminate\Support\Number;

/**
 * How a change to a post already live (a video's cover, the Facebook AI label)
 * is tried again after a failure a later try may fix (the network down, a
 * server error, a rate limit): after 1, 2, 5 and 10 minutes, then every 10
 * minutes while the job has tries left. A later reset time the network sent
 * wins, up to an hour. After the last try the post keeps a warning.
 */
final class CoverRetry
{
    /**
     * @var list<int>
     */
    public const array BACKOFF_SECONDS = [60, 120, 300, 600];

    /** The first try and one more per wait. */
    public const int TRIES = 5;

    public const int MAX_DELAY_SECONDS = 3600;

    /**
     * The wait after the given try (counted from 1), or until the network's
     * own reset when it is later.
     */
    public static function delayAfter(int $attempt, ?int $networkDelaySeconds = null): int
    {
        $backoff = Arr::get(self::BACKOFF_SECONDS, $attempt - 1, Arr::last(self::BACKOFF_SECONDS));

        if (blank($networkDelaySeconds)) {
            return $backoff;
        }

        return (int) Number::clamp($networkDelaySeconds, $backoff, self::MAX_DELAY_SECONDS);
    }

    /** The seconds until a reset time the network sent, if it sent one. */
    public static function delayUntil(?CarbonInterface $resetAt): ?int
    {
        return transform($resetAt, fn (CarbonInterface $at): int => (int) ceil(now()->diffInSeconds($at)));
    }
}
