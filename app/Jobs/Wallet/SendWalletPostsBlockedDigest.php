<?php

declare(strict_types=1);

namespace App\Jobs\Wallet;

use App\Actions\Wallet\PriceUnpaidXPost;
use App\Mail\WalletPostsBlocked;
use App\Models\Account;
use App\Models\Post;
use App\Support\Wallet\BalanceBlock;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;

class SendWalletPostsBlockedDigest implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public bool $deleteWhenMissingModels = true;

    public int $uniqueFor = 7200;

    public function __construct(public Account $account, public CarbonImmutable $hourStartsAt)
    {
        $this->onQueue('wallet');
    }

    public function uniqueId(): string
    {
        return "{$this->account->id}:{$this->hourStartsAt->toIso8601String()}";
    }

    public function handle(PriceUnpaidXPost $priceUnpaidXPost): void
    {
        if (! $this->account->hasActiveSubscription()) {
            return;
        }

        $posts = Post::query()
            ->with(['socialAccount', 'workspace'])
            ->whereIn('workspace_id', $this->account->workspaces()->select('id'))
            ->withLiveChannel()
            ->blockedForBalanceBetween($this->hourStartsAt, $this->hourStartsAt->addHour())
            ->get()
            ->each(fn (Post $post) => $post->workspace->setRelation('account', $this->account))
            ->filter(BalanceBlock::stoppedBeforeSending(...));

        if (blank($posts)) {
            return;
        }

        if (! Cache::add("wallet:posts-blocked-digest:{$this->uniqueId()}", true, now()->addDay())) {
            return;
        }

        Mail::to($this->account->owner)->send(new WalletPostsBlocked(
            $this->account->wallet->balance_micros,
            (int) $posts->sum(fn (Post $post): int => $priceUnpaidXPost->execute($post)),
            $posts->pluck('id')->values()->all(),
        ));
    }
}
