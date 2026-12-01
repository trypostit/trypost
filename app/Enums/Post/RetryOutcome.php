<?php

declare(strict_types=1);

namespace App\Enums\Post;

enum RetryOutcome: string
{
    case Queued = 'queued';

    case NotRetryable = 'not_retryable';

    case CommentUnconfirmed = 'comment_unconfirmed';

    case NeedsInstagramConfirmation = 'needs_instagram_confirmation';

    case HeldByBlock = 'held_by_block';

    case Changed = 'changed';

    public function errorField(): string
    {
        return match ($this) {
            self::NeedsInstagramConfirmation => 'instagram_comment_checked',
            self::Queued,
            self::NotRetryable,
            self::CommentUnconfirmed,
            self::HeldByBlock,
            self::Changed => 'post',
        };
    }

    public function message(): string
    {
        return match ($this) {
            self::Queued => 'A publish attempt was queued.',
            self::NotRetryable => 'Only a failed post with a channel can be retried.',
            self::CommentUnconfirmed => "Instagram didn't confirm the first comment. Check the post on Instagram before trying again.",
            self::NeedsInstagramConfirmation => 'Check on Instagram that the first comment is missing, then confirm.',
            self::HeldByBlock => 'The author or the account owner is blocked: unblock them to retry this post.',
            self::Changed => 'The post changed meanwhile; nothing was retried.',
        };
    }
}
