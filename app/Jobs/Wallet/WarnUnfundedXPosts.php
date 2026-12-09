<?php

declare(strict_types=1);

namespace App\Jobs\Wallet;

use App\Enums\Post\Status as PostStatus;
use App\Enums\SocialAccount\Platform;
use App\Enums\Wallet\WalletTransactionType;
use App\Mail\WalletPostsAtRisk;
use App\Models\Account;
use App\Models\Post;
use App\Models\Wallet;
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
            ->with('workspace.account.owner')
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
        $wallet = $account->walletOrCreate();

        if ($this->autoTopUpCovers($wallet)) {
            return;
        }

        if ($posts->every(fn (Post $post): bool => Cache::has(self::warnedKey($post)))) {
            return;
        }

        $costMicros = (int) $posts->sum(fn (Post $post): int => XPublishCost::remainingMicros($post));

        if ($costMicros <= $wallet->balance_micros) {
            return;
        }

        Mail::to($account->owner)->queue(new WalletPostsAtRisk($wallet, $posts->pluck('id')->all(), $costMicros));

        $posts->each(fn (Post $post): bool => Cache::put(self::warnedKey($post), true, now()->addHours(self::REMEMBER_HOURS)));
    }

    private function autoTopUpCovers(Wallet $wallet): bool
    {
        if (! $wallet->auto_top_up_enabled || filled($wallet->auto_top_up_failed_at)) {
            return false;
        }

        return ! $this->monthlyLimitReached($wallet);
    }

    private function monthlyLimitReached(Wallet $wallet): bool
    {
        if ($wallet->auto_top_up_monthly_limit_micros === null) {
            return false;
        }

        $monthTotalMicros = (int) $wallet->transactions()
            ->where('type', WalletTransactionType::AutoTopUp)
            ->where('created_at', '>=', now()->startOfMonth())
            ->sum('amount_micros');

        return $monthTotalMicros + $wallet->auto_top_up_amount_micros > $wallet->auto_top_up_monthly_limit_micros;
    }

    private static function warnedKey(Post $post): string
    {
        return "wallet:posts-at-risk:{$post->id}";
    }
}
