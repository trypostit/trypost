<?php

declare(strict_types=1);

namespace App\Actions\Inbox;

use App\Dto\Inbox\ChannelSelection;
use App\Enums\Inbox\InboxDateRange;
use App\Enums\Inbox\InboxTab;
use App\Enums\Inbox\ScoreLevel;
use App\Models\InboxMessage;
use App\Models\User;
use App\Models\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;

class CalculateInboxScore
{
    public const int CACHE_MINUTES = 10;

    public const int FAST_REPLY_SECONDS = 2 * 3600;

    public const int SLOW_REPLY_SECONDS = 48 * 3600;

    /** @var array{rate: float, speed: float, consistency: float} */
    public const array WEIGHTS = ['rate' => 0.5, 'speed' => 0.3, 'consistency' => 0.2];

    public const int FEW_COMMENTS = 5;

    public const int FEW_COMMENTS_RATE_CAP = 20;

    public const int SOME_COMMENTS = 10;

    public const int SOME_COMMENTS_RATE_CAP = 60;

    public const int FULL_RATE = 100;

    /**
     * How the workspace answers its comments and reviews over the user's
     * period, counted in whole days of their time zone (today included):
     * response rate, capped while there are few comments, response speed and
     * consistency, weighted into one score. Mentions and direct messages never
     * count. Without a comment in the period there is no score.
     *
     * @return array{score: ?int, level: ?string, response_rate: ?int, response_speed: ?int, consistency: ?int, comments_count: int, answered_count: int, range: string, window_days: int, starts_at: string, ends_at: string, timezone: string}
     */
    public static function execute(Workspace $workspace, User $user, ChannelSelection $channels, InboxDateRange $range): array
    {
        $timezone = self::timezoneOf($user);
        $now = CarbonImmutable::now();
        $today = $now->setTimezone($timezone)->startOfDay();
        $startsAt = $range->since()->setTimezone($timezone)->startOfDay()->addDay();

        $comments = self::inbound($workspace, $channels, $startsAt)
            ->toBase()
            ->get(['platform_created_at', 'answered_at'])
            ->map(fn (object $message): array => [
                'created_at' => CarbonImmutable::parse($message->platform_created_at, 'UTC')->setTimezone($timezone),
                'answered_at' => transform($message->answered_at, fn (string $answeredAt): CarbonImmutable => CarbonImmutable::parse($answeredAt, 'UTC')->setTimezone($timezone)),
            ]);
        $answered = $comments->filter(fn (array $comment): bool => filled($comment['answered_at']));

        $commentsCount = $comments->count();
        $answeredCount = $answered->count();
        $window = [
            'comments_count' => $commentsCount,
            'answered_count' => $answeredCount,
            'range' => $range->value,
            'window_days' => (int) $startsAt->diffInDays($today) + 1,
            'starts_at' => $startsAt->utc()->toIso8601String(),
            'ends_at' => $now->utc()->toIso8601String(),
            'timezone' => $timezone,
        ];

        if ($commentsCount === 0) {
            return ['score' => null, 'level' => null, 'response_rate' => null, 'response_speed' => null, 'consistency' => null, ...$window];
        }

        $rate = min($answeredCount / $commentsCount * 100, self::rateCap($commentsCount));
        $speed = $answered->sum(fn (array $comment): float => self::speedOf(max(0, (int) $comment['created_at']->diffInSeconds($comment['answered_at'])))) / max(1, $answeredCount);
        $daysWithComments = $comments->map(fn (array $comment): string => $comment['created_at']->toDateString())->unique();
        $daysAnswered = $answered
            ->filter(fn (array $comment): bool => $comment['answered_at']->isSameDay($comment['created_at']))
            ->map(fn (array $comment): string => $comment['created_at']->toDateString())
            ->unique();
        $consistency = $daysAnswered->count() / $daysWithComments->count() * 100;
        $score = (int) round(self::WEIGHTS['rate'] * $rate + self::WEIGHTS['speed'] * $speed + self::WEIGHTS['consistency'] * $consistency);

        return [
            'score' => $score,
            'level' => ScoreLevel::fromScore($score)->value,
            'response_rate' => (int) round($rate),
            'response_speed' => (int) round($speed),
            'consistency' => (int) round($consistency),
            ...$window,
        ];
    }

    /**
     * The score as read in the last ten minutes for this workspace, channel
     * scope, period, time zone and day; any inbox write in the workspace
     * starts over.
     *
     * @return array{score: ?int, level: ?string, response_rate: ?int, response_speed: ?int, consistency: ?int, comments_count: int, answered_count: int, range: string, window_days: int, starts_at: string, ends_at: string, timezone: string}
     */
    public static function cached(Workspace $workspace, User $user, ChannelSelection $channels, InboxDateRange $range): array
    {
        $timezone = self::timezoneOf($user);
        $scope = $channels->cacheKey();
        $day = CarbonImmutable::now($timezone)->toDateString();
        $version = Cache::get(self::versionKey($workspace->id), 0);
        $scopeHash = hash('xxh128', $scope);
        $key = "inbox-score.{$workspace->id}.{$version}.{$range->value}.{$timezone}.{$day}.{$scopeHash}";

        return Cache::remember($key, now()->addMinutes(self::CACHE_MINUTES), fn (): array => self::execute($workspace, $user, $channels, $range));
    }

    public static function forget(string $workspaceId): void
    {
        Cache::add(self::versionKey($workspaceId), 0);
        Cache::increment(self::versionKey($workspaceId));
    }

    public static function rateCap(int $commentsCount): int
    {
        return match (true) {
            $commentsCount < self::FEW_COMMENTS => self::FEW_COMMENTS_RATE_CAP,
            $commentsCount < self::SOME_COMMENTS => self::SOME_COMMENTS_RATE_CAP,
            default => self::FULL_RATE,
        };
    }

    /**
     * Full marks for a first reply within two hours, nothing from 48 hours,
     * a straight line between.
     */
    public static function speedOf(int $seconds): float
    {
        return match (true) {
            $seconds <= self::FAST_REPLY_SECONDS => 100.0,
            $seconds >= self::SLOW_REPLY_SECONDS => 0.0,
            default => (self::SLOW_REPLY_SECONDS - $seconds) / (self::SLOW_REPLY_SECONDS - self::FAST_REPLY_SECONDS) * 100,
        };
    }

    /**
     * @return Builder<InboxMessage>
     */
    private static function inbound(Workspace $workspace, ChannelSelection $channels, CarbonImmutable $startsAt): Builder
    {
        return InboxMessage::query()
            ->inbound()
            ->notRemoved()
            ->where('platform_created_at', '>=', $startsAt->utc())
            ->tap(fn (Builder $query) => $channels->constrain($query))
            ->whereHas('conversation', fn (Builder $conversations) => $conversations->visibleInTab($workspace, InboxTab::Comments));
    }

    private static function timezoneOf(User $user): string
    {
        return filled($user->timezone) ? (string) $user->timezone : 'UTC';
    }

    private static function versionKey(string $workspaceId): string
    {
        return "inbox-score:version:{$workspaceId}";
    }
}
