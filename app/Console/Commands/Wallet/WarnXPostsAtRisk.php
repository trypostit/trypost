<?php

declare(strict_types=1);

namespace App\Console\Commands\Wallet;

use App\Actions\Wallet\WarnOwnerOfXPostsAtRisk;
use App\Enums\SocialAccount\Platform;
use App\Models\Post;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;

class WarnXPostsAtRisk extends Command
{
    private const int WINDOW_HOURS = 24;

    protected $signature = 'wallets:warn-x-posts-at-risk';

    protected $description = 'Email the owners whose balance will not cover the X posts scheduled for the next 24 hours';

    public function handle(WarnOwnerOfXPostsAtRisk $warnOwner): int
    {
        Post::query()
            ->with('workspace.account.owner', 'workspace.account.wallet', 'workspace.account.subscriptions')
            ->onPlatforms([Platform::X])
            ->scheduled()
            ->whereBetween('scheduled_at', [now(), now()->addHours(self::WINDOW_HOURS)])
            ->get()
            ->groupBy(fn (Post $post): string => (string) $post->workspace->account_id)
            ->each(fn (Collection $posts) => $warnOwner->execute($posts->first()->workspace->account, $posts));

        return self::SUCCESS;
    }
}
