<?php

declare(strict_types=1);

namespace App\Actions\Admin\Post;

use App\Enums\SocialAccount\Platform;
use App\Exceptions\Social\ErrorCategory;
use App\Models\Post;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class ListFailedPosts
{
    /**
     * @param  list<Platform>  $platforms
     * @return Builder<Post>
     */
    public static function execute(array $platforms = [], ?ErrorCategory $category = null): Builder
    {
        return self::failed($platforms)
            ->with(['socialAccount', 'user', 'workspace.account.owner'])
            ->when($category, fn (Builder $query, ErrorCategory $category): Builder => $query->inErrorCategory($category))
            ->latestFailureFirst();
    }

    /**
     * @param  list<Platform>  $platforms
     * @return list<array{category: string, count: int}>
     */
    public static function categoryCounts(array $platforms = []): array
    {
        return self::failed($platforms)
            ->countPostsByErrorCategory()
            ->toBase()
            ->get()
            ->groupBy(fn (object $group): string => ErrorCategory::fromValueOrUnknown($group->category)->value)
            ->map(fn (Collection $groups, string $category): array => ['category' => $category, 'count' => (int) $groups->sum('total')])
            ->sortByDesc('count')
            ->values()
            ->all();
    }

    /**
     * @param  list<Platform>  $platforms
     * @return Builder<Post>
     */
    private static function failed(array $platforms): Builder
    {
        return Post::query()
            ->failed()
            ->publicationRefused()
            ->onPlatforms($platforms);
    }
}
