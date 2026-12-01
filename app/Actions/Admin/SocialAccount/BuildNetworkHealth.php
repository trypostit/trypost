<?php

declare(strict_types=1);

namespace App\Actions\Admin\SocialAccount;

use App\Enums\SocialAccount\Platform;
use App\Enums\SocialAccount\Status;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Support\Admin\PublishOutcomes;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

class BuildNetworkHealth
{
    /**
     * @return list<array{
     *     platform: string,
     *     label: string,
     *     channels: array{connected: int, token_expired: int, disconnected: int},
     *     last_24h: array{published: int, failed: int, failure_rate: float},
     *     last_7d: array{published: int, failed: int, failure_rate: float},
     *     last_failure_at: string|null
     * }>
     */
    public static function execute(): array
    {
        $now = CarbonImmutable::now('UTC');

        $channels = SocialAccount::query()
            ->countChannelsBy('platform', 'status')
            ->toBase()
            ->get()
            ->mapWithKeys(fn (object $group): array => ["{$group->platform}|{$group->status}" => (int) $group->total]);

        $lastDay = self::outcomesSince($now->subDay(), $now);
        $lastWeek = self::outcomesSince($now->subDays(7), $now);

        $lastFailures = Post::query()
            ->createdInTryPost()
            ->publicationRefused()
            ->where('posts.publication_updated_at', '>=', $now->subDays(7))
            ->select('posts.platform')
            ->selectRaw('max(posts.publication_updated_at) as last_failure_at')
            ->groupBy('posts.platform')
            ->toBase()
            ->pluck('last_failure_at', 'platform');

        return collect(Platform::enabled())
            ->map(fn (Platform $platform): array => [
                'platform' => $platform->value,
                'label' => $platform->label(),
                'channels' => [
                    'connected' => self::channelCount($channels, $platform, Status::Connected),
                    'token_expired' => self::channelCount($channels, $platform, Status::TokenExpired),
                    'disconnected' => self::channelCount($channels, $platform, Status::Disconnected),
                ],
                'last_24h' => PublishOutcomes::tally($lastDay->get($platform->value, collect())),
                'last_7d' => PublishOutcomes::tally($lastWeek->get($platform->value, collect())),
                'last_failure_at' => self::toIso8601OrNull($lastFailures->get($platform->value)),
            ])
            ->sortByDesc(fn (array $network): array => [data_get($network, 'last_24h.failure_rate'), data_get($network, 'last_24h.failed')])
            ->values()
            ->all();
    }

    /** @return Collection<string, Collection<int, array{publish_status: string, total: int}>> */
    private static function outcomesSince(CarbonImmutable $since, CarbonImmutable $now): Collection
    {
        return Post::query()
            ->createdInTryPost()
            ->settledBetween($since, $now)
            ->countPostsBy('posts.platform', 'posts.publish_status')
            ->toBase()
            ->get()
            ->map(fn (object $group): array => [
                'platform' => (string) $group->platform,
                'publish_status' => (string) $group->publish_status,
                'total' => (int) $group->total,
            ])
            ->groupBy('platform');
    }

    /**
     * @param  Collection<string, int>  $channels
     */
    private static function channelCount(Collection $channels, Platform $platform, Status $status): int
    {
        return (int) $channels->get("{$platform->value}|{$status->value}", 0);
    }

    private static function toIso8601OrNull(?string $timestamp): ?string
    {
        if (blank($timestamp)) {
            return null;
        }

        return CarbonImmutable::parse($timestamp, 'UTC')->toIso8601String();
    }
}
