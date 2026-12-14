<?php

declare(strict_types=1);

namespace App\Console\Commands\Wallet;

use App\Actions\Wallet\PriceUnpaidXPost;
use App\Enums\Billing\Currency;
use App\Enums\SocialAccount\Platform;
use App\Mail\WalletPostsAtRisk;
use App\Models\Account;
use App\Models\Post;
use App\Models\Wallet;
use App\Services\Wallet\ExchangeRate;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;

class WarnXPostsAtRisk extends Command
{
    private const int WINDOW_HOURS = 24;

    private const int WARNED_REMEMBERED_HOURS = 48;

    protected $signature = 'wallets:warn-x-posts-at-risk';

    protected $description = 'Email the owners whose balance will not cover the X posts scheduled for the next 24 hours';

    public function handle(): int
    {
        Post::query()
            ->with('workspace.account.owner', 'workspace.account.wallet', 'workspace.account.subscriptions')
            ->onPlatforms([Platform::X])
            ->scheduled()
            ->whereBetween('scheduled_at', [now(), now()->addHours(self::WINDOW_HOURS)])
            ->get()
            ->groupBy(fn (Post $post): string => (string) $post->workspace->account_id)
            ->each(fn (Collection $posts) => $this->warnOwnerIfUncovered($posts->first()->workspace->account, $posts));

        return self::SUCCESS;
    }

    /**
     * @param  Collection<int, Post>  $posts
     */
    private function warnOwnerIfUncovered(Account $account, Collection $posts): void
    {
        $wallet = $account->wallet;

        if (! $account->hasActiveSubscription()) {
            return;
        }

        if ($posts->every(fn (Post $post): bool => Cache::has(self::warnedKey($post)))) {
            return;
        }

        $balanceMicros = $wallet->balance_micros;
        $costMicros = (int) $posts->sum(fn (Post $post): int => app(PriceUnpaidXPost::class)->execute($post));

        if ($costMicros <= $balanceMicros) {
            return;
        }

        if ($wallet->autoTopUpWouldCover($costMicros) && self::canAutoTopUpPay($wallet)) {
            return;
        }

        if (! Cache::add(self::accountWarnedKey($account), true, now()->addDay())) {
            return;
        }

        Mail::to($account->owner)->send(new WalletPostsAtRisk($account->owner, $posts->pluck('id')->all(), $costMicros, $balanceMicros));

        $posts->each(function (Post $post): void {
            Cache::put(self::warnedKey($post), true, now()->addHours(self::WARNED_REMEMBERED_HOURS));
        });
    }

    private static function canAutoTopUpPay(Wallet $wallet): bool
    {
        if (filled($wallet->auto_top_up_pending_payment)) {
            return true;
        }

        $currency = $wallet->autoTopUpCurrency();

        if ($currency === Currency::Usd) {
            return true;
        }

        return filled(ExchangeRate::fromDollarsOrNull($currency));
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
