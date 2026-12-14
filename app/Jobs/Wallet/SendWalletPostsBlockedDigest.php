<?php

declare(strict_types=1);

namespace App\Jobs\Wallet;

use App\Enums\Post\PublishStatus;
use App\Exceptions\Social\ErrorCategory;
use App\Mail\WalletPostsBlocked;
use App\Models\Account;
use App\Models\Post;
use App\Support\Wallet\BalanceBlock;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;

class SendWalletPostsBlockedDigest implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public bool $deleteWhenMissingModels = true;

    public int $uniqueFor = 7200;

    public function __construct(public Account $account, public string $hourStartsAt)
    {
        $this->onQueue('wallet');
    }

    public function uniqueId(): string
    {
        return "{$this->account->id}:{$this->hourStartsAt}";
    }

    public function handle(): void
    {
        if (! $this->account->hasActiveSubscription()) {
            return;
        }

        $hour = CarbonImmutable::parse($this->hourStartsAt);

        $postIds = Post::query()
            ->whereIn('workspace_id', $this->account->workspaces()->select('id'))
            ->failed()
            ->publicationIn(PublishStatus::Failed)
            ->inErrorCategory(ErrorCategory::InsufficientBalance)
            ->where('publication_updated_at', '>=', $hour)
            ->where('publication_updated_at', '<', $hour->addHour())
            ->get(['id', 'error_context'])
            ->filter(BalanceBlock::stoppedBeforeSending(...))
            ->pluck('id')
            ->all();

        if (blank($postIds)) {
            return;
        }

        Mail::to($this->account->owner)->send(new WalletPostsBlocked($this->account->wallet->balance_micros, $postIds));
    }
}
