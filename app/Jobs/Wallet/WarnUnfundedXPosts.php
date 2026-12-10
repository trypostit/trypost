<?php

declare(strict_types=1);

namespace App\Jobs\Wallet;

use App\Enums\Post\Status as PostStatus;
use App\Enums\SocialAccount\Platform;
use App\Mail\WalletPostsAtRisk;
use App\Models\Account;
use App\Models\Post;
use App\Support\Wallet\WalletBilling;
use App\Support\Wallet\XPublishCost;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;

class WarnUnfundedXPosts implements ShouldQueue
{
    use Queueable;

    private const int WINDOW_HOURS = 24;

    private const int REMEMBER_HOURS = 48;

    public function __construct()
    {
        $this->onQueue('wallet');
    }

    public function handle(): void
    {
        if (! WalletBilling::applies()) {
            return;
        }

        Post::query()
            ->with('workspace.account.owner', 'workspace.account.wallet')
            ->where('platform', Platform::X)
            ->where('status', PostStatus::Scheduled)
            ->whereBetween('scheduled_at', [now(), now()->addHours(self::WINDOW_HOURS)])
            ->get()
            ->groupBy(fn (Post $post): string => (string) $post->workspace->account_id)
            ->each(fn (Collection $posts) => $this->warn($posts->first()->workspace->account, $posts));
    }

    /**
     * @param  Collection<int, Post>  $posts
     */
    private function warn(Account $account, Collection $posts): void
    {
        $wallet = $account->wallet;

        if (blank($account->owner)) {
            return;
        }

        if ($wallet?->autoTopUpCovers() === true) {
            return;
        }

        if ($posts->every(fn (Post $post): bool => Cache::has(self::warnedKey($post)))) {
            return;
        }

        $balanceMicros = (int) $wallet?->balance_micros;
        $costMicros = (int) $posts->sum(fn (Post $post): int => XPublishCost::remainingMicros($post));

        if ($costMicros <= $balanceMicros) {
            return;
        }

        if (! Cache::add(self::accountWarnedKey($account), true, now()->addDay())) {
            return;
        }

        Mail::to($account->owner)->queue(new WalletPostsAtRisk($account, $posts->pluck('id')->all(), $costMicros, $balanceMicros));

        $posts->each(fn (Post $post): bool => Cache::put(self::warnedKey($post), true, now()->addHours(self::REMEMBER_HOURS)));
    }

    private static function accountWarnedKey(Account $account): string
    {
        return "wallet:posts-at-risk-account:{$account->id}";
    }

    private static function warnedKey(Post $post): string
    {
        return "wallet:posts-at-risk:{$post->id}";
    }
}
