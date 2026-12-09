<?php

declare(strict_types=1);

namespace App\Actions\Admin\Quota;

use App\Enums\SocialAccount\Platform;
use App\Enums\Wallet\WalletOperation;
use App\Models\Post;
use App\Services\Social\ContentSanitizer;
use App\Support\ThreadReplies;
use App\Support\Wallet\Micros;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

class BuildXCostEstimate
{
    /**
     * @param  list<string>  $days  UTC calendar days, `Y-m-d`
     * @param  array<string, int>  $readsByDay
     * @return list<array{date: string, reads: int, plain: int, with_link: int, cost_reads: float, cost_plain: float, cost_with_link: float}>
     */
    public static function execute(array $days, array $readsByDay): array
    {
        if (blank($days)) {
            return [];
        }

        $created = self::createdByDay(collect($days)->min(), collect($days)->max());

        return collect($days)
            ->map(function (string $day) use ($created, $readsByDay): array {
                $reads = (int) data_get($readsByDay, $day, 0);
                $plain = (int) data_get($created, "{$day}.plain", 0);
                $withLink = (int) data_get($created, "{$day}.with_link", 0);

                return [
                    'date' => $day,
                    'reads' => $reads,
                    'plain' => $plain,
                    'with_link' => $withLink,
                    'cost_reads' => round(WalletOperation::XPostRead->costOf($reads) / Micros::PER_DOLLAR, 3),
                    'cost_plain' => round(WalletOperation::XPostCreate->costOf($plain) / Micros::PER_DOLLAR, 3),
                    'cost_with_link' => round(WalletOperation::XPostCreateWithUrl->costOf($withLink) / Micros::PER_DOLLAR, 3),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @return Collection<string, array{plain: int, with_link: int}>
     */
    private static function createdByDay(string $first, string $last): Collection
    {
        $sanitizer = app(ContentSanitizer::class);

        return Post::query()
            ->createdInTryPost()
            ->onPlatforms([Platform::X])
            ->wentOut()
            ->whereBetween('posts.published_at', [
                CarbonImmutable::parse($first, 'UTC')->startOfDay(),
                CarbonImmutable::parse($last, 'UTC')->endOfDay(),
            ])
            ->select(['id', 'content', 'meta', 'thread_reply_ids', 'published_at', 'platform'])
            ->cursor()
            ->map(function (Post $post) use ($sanitizer): array {
                $texts = collect(self::textsSent($post));
                $withLink = $texts->filter(fn (string $text): bool => $sanitizer->containsXLink($sanitizer->sanitize($text, Platform::X)))->count();

                return ['date' => $post->published_at->utc()->toDateString(), 'plain' => $texts->count() - $withLink, 'with_link' => $withLink];
            })
            ->groupBy('date')
            ->map(fn (Collection $posts): array => ['plain' => (int) $posts->sum('plain'), 'with_link' => (int) $posts->sum('with_link')])
            ->collect();
    }

    /** @return list<string> */
    private static function textsSent(Post $post): array
    {
        $liveReplies = collect($post->thread_reply_ids)->count();

        return [
            (string) $post->content,
            ...collect(ThreadReplies::of($post->meta))->take($liveReplies)->pluck('text')->all(),
        ];
    }
}
