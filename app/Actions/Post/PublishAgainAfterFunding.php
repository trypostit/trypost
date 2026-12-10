<?php

declare(strict_types=1);

namespace App\Actions\Post;

use App\Actions\Wallet\ChargeWallet;
use App\Enums\Post\RetryOutcome;
use App\Enums\Wallet\WalletOperation;
use App\Exceptions\Social\ErrorCategory;
use App\Exceptions\Wallet\InsufficientBalanceException;
use App\Models\Post;
use App\Support\Wallet\WalletBilling;
use App\Support\Wallet\XPublishCost;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class PublishAgainAfterFunding
{
    public function __construct(
        private readonly RetryFailedPost $retryFailedPost,
        private readonly ChargeWallet $chargeWallet,
    ) {}

    public function isBlockedForBalance(Post $post): bool
    {
        if (! $this->failedForBalance($post)) {
            return false;
        }

        return blank($this->retryFailedPost->blocker($post));
    }

    /**
     * `isBlockedForBalance()` for a list, with one query for the blocks and
     * no relation left on the posts, whose cards serialize every relation.
     *
     * @param  Collection<int, Post>  $posts
     * @return Collection<int, string>
     */
    public function idsBlockedForBalance(Collection $posts): Collection
    {
        $candidates = $posts
            ->filter(fn (Post $post): bool => $this->failedForBalance($post))
            ->filter(fn (Post $post): bool => blank($this->retryFailedPost->commentBlocker($post)));

        if ($candidates->isEmpty()) {
            return collect();
        }

        $held = Post::query()->whereKey($candidates->pluck('id'))->heldByBlock()->pluck('id');

        return $candidates->pluck('id')->diff($held)->values();
    }

    public function failedForBalance(Post $post): bool
    {
        if (! WalletBilling::applies() || ! $this->retryFailedPost->isRetryable($post)) {
            return false;
        }

        if (ErrorCategory::tryFromContext($post->error_context) !== ErrorCategory::InsufficientBalance) {
            return false;
        }

        return ! $this->retryFailedPost->needsNetworkConfirmation($post);
    }

    /**
     * @throws ValidationException when the wallet still cannot cover what is left to send, or the post changed meanwhile
     */
    public function execute(Post $post): void
    {
        if (filled($this->retryFailedPost->blocker($post))) {
            throw $this->unavailable();
        }

        try {
            $this->chargeWallet->assertCovers($post->workspace->account, XPublishCost::remainingMicros($post), WalletOperation::XPostCreate);
        } catch (InsufficientBalanceException) {
            throw ValidationException::withMessages(['post' => __('posts.errors.x_insufficient_balance')]);
        }

        $outcome = $this->retryFailedPost->execute($post);

        if ($outcome === RetryOutcome::Queued) {
            return;
        }

        throw $this->unavailable();
    }

    private function unavailable(): ValidationException
    {
        return ValidationException::withMessages(['post' => __('posts.errors.publish_again_unavailable')]);
    }
}
