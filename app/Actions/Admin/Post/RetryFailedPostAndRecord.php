<?php

declare(strict_types=1);

namespace App\Actions\Admin\Post;

use App\Actions\Admin\RecordAction;
use App\Actions\Post\RetryFailedPost;
use App\Enums\Admin\ActionType;
use App\Enums\Post\RetryOutcome;
use App\Models\Post;
use App\Models\User;

class RetryFailedPostAndRecord
{
    public function __construct(
        private readonly RetryFailedPost $retryFailedPost,
        private readonly RecordAction $recordAction,
    ) {}

    public function execute(User $admin, Post $post, bool $confirmedMissingOnNetwork): RetryOutcome
    {
        $outcome = $this->retryFailedPost->execute($post, $confirmedMissingOnNetwork);

        if ($outcome === RetryOutcome::Queued) {
            $this->recordAction->execute($admin, ActionType::RetryPost, $post, ['platform' => $post->platform?->value]);
        }

        return $outcome;
    }
}
