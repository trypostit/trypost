<?php

declare(strict_types=1);

namespace App\Actions\Admin\Quota;

use App\Enums\Post\PublishStatus;
use App\Enums\SocialAccount\Platform;
use App\Models\Post;
use App\Services\Social\ContentSanitizer;
use App\Support\Admin\Quota\XPricing;
use App\Support\ThreadReplies;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

class BuildXCostEstimate
{
    /**
     * @param  list<string>  $days  UTC calendar days, `Y-m-d`
     * @param  array<string, int>  $readsByDay
     * @return list<array{date: string, reads: int, created: int, created_with_link: int, cost_reads: float, cost_created: float, cost_created_with_link: float}>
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
                    'created' => $plain,
                    'created_with_link' => $withLink,
                    'cost_reads' => round($reads * XPricing::POST_READ, 3),
                    'cost_created' => round($plain * XPricing::POST_CREATE, 3),
                    'cost_created_with_link' => round($withLink * XPricing::POST_CREATE_WITH_URL, 3),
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
            ->where('posts.platform', Platform::X)
            ->whereIn('posts.publish_status', PublishStatus::wentOutCases())
            ->whereBetween('posts.published_at', [
                CarbonImmutable::parse($first, 'UTC')->startOfDay(),
                CarbonImmutable::parse($last, 'UTC')->endOfDay(),
            ])
            ->get(['id', 'content', 'meta', 'thread_reply_ids', 'published_at', 'platform'])
            ->groupBy(fn (Post $post): string => $post->published_at->clone()->utc()->toDateString())
            ->map(function (Collection $posts) use ($sanitizer): array {
                $texts = $posts->flatMap(fn (Post $post): array => self::textsSent($post));
                $withLink = $texts->filter(fn (string $text): bool => $sanitizer->containsXLink($sanitizer->sanitize($text, Platform::X)))->count();

                return ['plain' => $texts->count() - $withLink, 'with_link' => $withLink];
            });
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
