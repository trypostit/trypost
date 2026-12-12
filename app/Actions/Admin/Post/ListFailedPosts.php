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
     * @param  list<ErrorCategory>  $categories
     * @return Builder<Post>
     */
    public static function execute(array $platforms = [], array $categories = []): Builder
    {
        return Post::query()
            ->failed()
            ->publicationRefused()
            ->onPlatforms($platforms)
            ->with(['socialAccount', 'user', 'workspace.account.owner'])
            ->when($categories, fn (Builder $query): Builder => $query->inAnyErrorCategory($categories))
            ->latestFailureFirst();
    }

    /**
     * @param  list<Platform>  $platforms
     * @return list<array{category: string, count: int}>
     */
    public static function categoryCounts(array $platforms = []): array
    {
        return Post::query()
            ->failed()
            ->publicationRefused()
            ->onPlatforms($platforms)
            ->countPostsByErrorCategory()
            ->toBase()
            ->get()
            ->groupBy(fn (object $group): string => ErrorCategory::fromValueOrUnknown($group->category)->value)
            ->map(fn (Collection $groups, string $category): array => ['category' => $category, 'count' => (int) $groups->sum('total')])
            ->sortByDesc('count')
            ->values()
            ->all();
    }
}
