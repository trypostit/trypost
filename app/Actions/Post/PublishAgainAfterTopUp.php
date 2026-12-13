<?php

declare(strict_types=1);

namespace App\Actions\Post;

use App\Actions\Wallet\ChargeWallet;
use App\Enums\Post\RetryOutcome;
use App\Enums\Wallet\Operation;
use App\Exceptions\Wallet\InsufficientBalanceException;
use App\Models\Post;
use App\Models\User;
use App\Support\Wallet\XPublishCost;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class PublishAgainAfterTopUp
{
    public function __construct(
        private readonly RetryFailedPost $retryFailedPost,
        private readonly ChargeWallet $chargeWallet,
    ) {}

    public function canPublishAgain(Post $post): bool
    {
        return filled($this->idsPublishableAgain(collect([$post])));
    }

    /**
     * One query for the blocks of the whole list, and no relation left on
     * the posts, whose cards serialize every relation.
     *
     * @param  Collection<int, Post>  $posts
     * @return Collection<int, string>
     */
    public function idsPublishableAgain(Collection $posts): Collection
    {
        $candidates = $posts->filter(fn (Post $post): bool => $this->isFailedForBalance($post));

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
    public function idsPublishableAgainBy(?User $viewer, Collection $posts): Collection
    {
        if (blank($viewer)) {
            return collect();
        }

        $publishable = $posts->whereIn('id', $this->idsPublishableAgain($posts));

        return $publishable
            ->groupBy('workspace_id')
            ->filter(fn (Collection $workspacePosts): bool => Gate::forUser($viewer)->allows('publishAgain', $workspacePosts->first()))
            ->flatten(1)
            ->pluck('id')
            ->values();
    }

    private function isFailedForBalance(Post $post): bool
    {
        if (! $this->retryFailedPost->isRetryable($post)) {
            return false;
        }

        if (! $post->failedForBalance()) {
            return false;
        }

        return blank($this->retryFailedPost->check($post));
    }

    /**
     * @throws ValidationException when the wallet still cannot cover what is left to send, or the post changed meanwhile
     */
    public function execute(Post $post): void
    {
        if (! $this->canPublishAgain($post)) {
            throw $this->unavailable();
        }

        try {
            $this->chargeWallet->assertCovers($post->workspace->account, XPublishCost::unpaidCostMicros($post), Operation::XPostCreate);
        } catch (InsufficientBalanceException) {
            throw ValidationException::withMessages(['post' => __('posts.errors.x.insufficient_balance')]);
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
