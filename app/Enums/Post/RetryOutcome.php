<?php

declare(strict_types=1);

namespace App\Enums\Post;

enum RetryOutcome: string
{
    case Queued = 'queued';

    case NotRetryable = 'not_retryable';

    case CommentUnconfirmed = 'comment_unconfirmed';

    case NeedsInstagramConfirmation = 'needs_instagram_confirmation';

    case OwnerBlocked = 'owner_blocked';

    case Changed = 'changed';

    public function errorField(): string
    {
        return match ($this) {
            self::NeedsInstagramConfirmation => 'instagram_comment_checked',
            self::Queued,
            self::NotRetryable,
            self::CommentUnconfirmed,
            self::OwnerBlocked,
            self::Changed => 'post',
        };
    }

    public function message(): string
    {
        return match ($this) {
            self::Queued => 'A publish attempt was queued.',
            self::NotRetryable => 'Only a failed post with a channel can be retried.',
            self::CommentUnconfirmed => __('posts.errors.instagram.comment_unconfirmed'),
            self::NeedsInstagramConfirmation => 'Check on Instagram that the first comment is missing, then confirm.',
            self::OwnerBlocked => 'The account owner is blocked: unblock them to retry this post.',
            self::Changed => 'The post changed meanwhile; nothing was retried.',
        };
    }
}
