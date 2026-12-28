<?php

declare(strict_types=1);

namespace App\Enums\Inbox;

use App\Enums\GoogleBusiness\ReviewReplyState as GoogleReviewReplyState;

enum ReviewReplyState: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';

    public static function fromGoogle(GoogleReviewReplyState $state, self $whenUnspecified): self
    {
        return match ($state) {
            GoogleReviewReplyState::Pending => self::Pending,
            GoogleReviewReplyState::Approved => self::Approved,
            GoogleReviewReplyState::Rejected => self::Rejected,
            GoogleReviewReplyState::Unspecified => $whenUnspecified,
        };
    }
}
