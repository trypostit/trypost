<?php

declare(strict_types=1);

namespace App\Actions\Post;

use App\Actions\Activity\RecordAdminAction;
use App\Enums\Activity\AdminActionType;
use App\Enums\Post\RetryOutcome;
use App\Models\Post;
use App\Models\User;

class RetryFailedPostFromAdmin
{
    public function __construct(
        private readonly RetryFailedPost $retryFailedPost,
        private readonly RecordAdminAction $recordAdminAction,
    ) {}

    public function execute(User $admin, Post $post, bool $instagramCommentChecked): RetryOutcome
    {
        $outcome = $this->retryFailedPost->execute($post, $instagramCommentChecked);

        if ($outcome === RetryOutcome::Queued) {
            $this->recordAdminAction->execute($admin, AdminActionType::RetryFailedPostFromAdmin, $post, ['platform' => $post->platform?->value]);
        }

        return $outcome;
    }
}
