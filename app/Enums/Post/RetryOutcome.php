<?php

declare(strict_types=1);

namespace App\Enums\Post;

enum RetryOutcome: string
{
    case Queued = 'queued';

    case NotRetryable = 'not_retryable';

    case CommentPendingWithoutPost = 'comment_pending_without_post';

    case AwaitsNetworkCheck = 'awaits_network_check';

    case HeldByBlock = 'held_by_block';

    case ChangedMeanwhile = 'changed_meanwhile';

    public function errorField(): string
    {
        return match ($this) {
            self::AwaitsNetworkCheck => 'confirmed_missing_on_network',
            self::Queued,
            self::NotRetryable,
            self::CommentPendingWithoutPost,
            self::HeldByBlock,
            self::ChangedMeanwhile => 'post',
        };
    }

    public function message(): string
    {
        return match ($this) {
            self::Queued => 'A publish attempt was queued.',
            self::NotRetryable => 'Only a failed post with a channel can be retried.',
            self::CommentPendingWithoutPost => "Instagram didn't confirm the first comment. Check the post on Instagram before trying again.",
            self::AwaitsNetworkCheck => 'Check on the network that what TryPost sent is missing, then confirm.',
            self::HeldByBlock => 'The author or the account owner is blocked: unblock them to retry this post.',
            self::ChangedMeanwhile => 'The post changed meanwhile; nothing was retried.',
        };
    }
}
