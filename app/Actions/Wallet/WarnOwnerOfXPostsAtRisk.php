<?php

declare(strict_types=1);

namespace App\Actions\Wallet;

use App\Mail\WalletPostsAtRisk;
use App\Models\Account;
use App\Models\Post;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;

class WarnOwnerOfXPostsAtRisk
{
    private const int WARNED_REMEMBERED_HOURS = 48;

    public function __construct(private MeasureUncoveredXPosts $measureUncoveredXPosts) {}

    /**
     * The balance must cover every post of the window, so all of them are
     * measured; the email lists only the posts not warned about yet.
     *
     * @param  Collection<int, Post>  $posts
     */
    public function execute(Account $account, Collection $posts): void
    {
        if (! $account->hasActiveSubscription()) {
            return;
        }

        $unwarned = $posts->reject(fn (Post $post): bool => Cache::has(self::warnedKey($post)));

        if (blank($unwarned)) {
            return;
        }

        $costMicros = $this->measureUncoveredXPosts->execute($account->wallet, $posts);

        if (blank($costMicros)) {
            return;
        }

        if (! Cache::add(self::accountWarnedKey($account), true, now()->addDay())) {
            return;
        }

        Mail::to($account->owner)->send(new WalletPostsAtRisk($account->owner, $unwarned->pluck('id')->values()->all(), $costMicros, $account->wallet->balance_micros));

        $unwarned->each(function (Post $post): void {
            Cache::put(self::warnedKey($post), true, now()->addHours(self::WARNED_REMEMBERED_HOURS));
        });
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
