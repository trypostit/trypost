<?php

declare(strict_types=1);

namespace App\Actions\Admin\Post;

use App\Enums\SocialAccount\Platform;
use App\Models\Post;
use Illuminate\Database\Eloquent\Builder;

class ListPublishedPosts
{
    /**
     * @param  list<Platform>  $platforms
     * @return Builder<Post>
     */
    public static function execute(array $platforms = []): Builder
    {
        return Post::query()
            ->published()
            ->createdInTryPost()
            ->wentOut()
            ->onPlatforms($platforms)
            ->with(['socialAccount', 'workspace.account.owner'])
            ->orderByDesc('posts.published_at')
            ->orderByDesc('posts.id');
    }
}
