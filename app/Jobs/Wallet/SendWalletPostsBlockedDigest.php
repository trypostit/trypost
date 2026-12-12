<?php

declare(strict_types=1);

namespace App\Jobs\Wallet;

use App\Enums\Post\PublishStatus;
use App\Exceptions\Social\ErrorCategory;
use App\Mail\WalletPostsBlocked;
use App\Models\Account;
use App\Models\Post;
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

    private const int CUTOFF_REMEMBERED_DAYS = 7;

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
        if (blank($this->account->owner) || ! $this->account->canFundWallet()) {
            return;
        }

        $until = now();
        $since = $this->lastCutoff() ?? CarbonImmutable::parse($this->hourStartsAt)->subHour();

        $postIds = Post::query()
            ->whereIn('workspace_id', $this->account->workspaces()->select('id'))
            ->failed()
            ->publicationIn(PublishStatus::Failed)
            ->inErrorCategory(ErrorCategory::InsufficientBalance)
            ->where('publication_updated_at', '>', $since)
            ->where('publication_updated_at', '<=', $until)
            ->get(['id', 'error_context'])
            ->filter(fn (Post $post): bool => $post->wasBlockedForBalanceBeforeSending())
            ->pluck('id')
            ->all();

        if (blank($postIds)) {
            return;
        }

        Mail::to($this->account->owner)->send(new WalletPostsBlocked($this->account->walletOrCreate()->balance_micros, $postIds));

        Cache::put($this->cutoffKey(), $until->toIso8601String(), now()->addDays(self::CUTOFF_REMEMBERED_DAYS));
    }

    private function lastCutoff(): ?CarbonImmutable
    {
        $cutoff = Cache::get($this->cutoffKey());

        if (blank($cutoff)) {
            return null;
        }

        return CarbonImmutable::parse($cutoff);
    }

    private function cutoffKey(): string
    {
        return "wallet:posts-blocked-digest-cutoff:{$this->account->id}";
    }
}
