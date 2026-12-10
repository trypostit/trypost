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
use Illuminate\Validation\ValidationException;

class PublishAgainAfterFunding
{
    public function __construct(
        private readonly RetryFailedPost $retryFailedPost,
        private readonly ChargeWallet $chargeWallet,
    ) {}

    public function isBlockedForBalance(Post $post): bool
    {
        if (! WalletBilling::applies() || ! $this->retryFailedPost->isRetryable($post)) {
            return false;
        }

        return ErrorCategory::tryFromContext($post->error_context) === ErrorCategory::InsufficientBalance;
    }

    /**
     * @throws ValidationException when the wallet still cannot cover what is left to send, or the post changed meanwhile
     */
    public function execute(Post $post): void
    {
        try {
            $this->chargeWallet->assertCovers($post->workspace->account, XPublishCost::remainingMicros($post), WalletOperation::XPostCreate);
        } catch (InsufficientBalanceException) {
            throw ValidationException::withMessages(['post' => __('posts.errors.x_insufficient_balance')]);
        }

        $outcome = $this->retryFailedPost->execute($post);

        if ($outcome === RetryOutcome::Queued) {
            return;
        }

        throw ValidationException::withMessages([$outcome->errorField() => $outcome->message()]);
    }
}
