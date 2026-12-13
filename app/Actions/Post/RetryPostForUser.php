<?php

declare(strict_types=1);

namespace App\Actions\Post;

use App\Actions\Wallet\ChargeWallet;
use App\Enums\Post\RetryOutcome;
use App\Enums\Wallet\Operation;
use App\Exceptions\Social\ErrorCategory;
use App\Exceptions\Wallet\InsufficientBalanceException;
use App\Models\Post;
use App\Models\User;
use App\Support\Wallet\XPublishCost;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class RetryPostForUser
{
    public function __construct(
        private readonly RetryFailedPost $retryFailedPost,
        private readonly ChargeWallet $chargeWallet,
    ) {}

    public function canRetry(Post $post): bool
    {
        return filled($this->idsRetryable(collect([$post])));
    }

    /**
     * One query for the blocks of the whole list, and no relation left on
     * the posts, whose cards serialize every relation.
     *
     * @param  Collection<int, Post>  $posts
     * @return Collection<int, string>
     */
    public function idsRetryable(Collection $posts): Collection
    {
        $candidates = $posts->filter(fn (Post $post): bool => $this->isRetryable($post));

        if (blank($candidates)) {
            return collect();
        }

        $held = Post::query()->whereKey($candidates->pluck('id'))->heldByBlock()->pluck('id');

        return $candidates->pluck('id')->diff($held)->values();
    }

    /**
     * The policy reads only the post's workspace, so it is asked once per workspace.
     *
     * @param  Collection<int, Post>  $posts
     * @return Collection<int, string>
     */
    public function idsRetryableBy(?User $viewer, Collection $posts): Collection
    {
        if (blank($viewer)) {
            return collect();
        }

        $retryable = $posts->whereIn('id', $this->idsRetryable($posts));

        return $retryable
            ->groupBy('workspace_id')
            ->filter(fn (Collection $workspacePosts): bool => Gate::forUser($viewer)->allows('retry', $workspacePosts->first()))
            ->flatten(1)
            ->pluck('id')
            ->values();
    }

    private function isRetryable(Post $post): bool
    {
        if (! $this->retryFailedPost->isRetryable($post)) {
            return false;
        }

        $category = ErrorCategory::tryFromContext($post->error_context);

        if (blank($category)) {
            return false;
        }

        if (! $category->isRetryableByUser()) {
            return false;
        }

        return blank($this->retryFailedPost->check($post));
    }

    /**
     * @throws ValidationException when the wallet still cannot cover what is left to send, or the post changed meanwhile
     */
    public function execute(Post $post): void
    {
        if (! $this->canRetry($post)) {
            throw $this->unavailable();
        }

        $this->ensureWalletCovers($post);

        $outcome = $this->retryFailedPost->execute($post);

        if ($outcome === RetryOutcome::Queued) {
            return;
        }

        throw $this->unavailable();
    }

    /**
     * @throws ValidationException
     */
    private function ensureWalletCovers(Post $post): void
    {
        $costMicros = XPublishCost::unpaidCostMicrosOrNull($post);

        if (blank($costMicros)) {
            return;
        }

        try {
            $this->chargeWallet->assertCovers($post->workspace->account, $costMicros, Operation::XPostCreate);
        } catch (InsufficientBalanceException) {
            throw ValidationException::withMessages(['post' => __('posts.errors.x.insufficient_balance')]);
        }
    }

    private function unavailable(): ValidationException
    {
        return ValidationException::withMessages(['post' => __('posts.errors.retry_unavailable')]);
    }
}
