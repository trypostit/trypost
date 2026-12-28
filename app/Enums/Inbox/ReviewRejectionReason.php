<?php

declare(strict_types=1);

namespace App\Enums\Inbox;

/**
 * Why Google refused a review reply, grouped from its policy violation into
 * what the user can act on.
 */
enum ReviewRejectionReason: string
{
    case ProfileRestricted = 'profile_restricted';
    case ProfileNotVerified = 'profile_not_verified';
    case OwnershipRevoked = 'ownership_revoked';
    case Promotional = 'promotional';
    case Spam = 'spam';
    case Offensive = 'offensive';
    case PersonalInfo = 'personal_info';
    case Unsafe = 'unsafe';
    case Misleading = 'misleading';
    case ModerationError = 'moderation_error';
    case Policy = 'policy';

    public function message(): string
    {
        return __("inbox.review.rejection.{$this->value}");
    }
}
