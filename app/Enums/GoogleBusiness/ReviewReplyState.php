<?php

declare(strict_types=1);

namespace App\Enums\GoogleBusiness;

/**
 * @see https://developers.google.com/my-business/reference/rest/v4/accounts.locations.reviews#ReviewReplyState
 */
enum ReviewReplyState: string
{
    case Unspecified = 'REVIEW_REPLY_STATE_UNSPECIFIED';
    case Pending = 'PENDING';
    case Approved = 'APPROVED';
    case Rejected = 'REJECTED';

    /**
     * Takes the value as decoded from Google's JSON, which may hold anything:
     * a missing value, or one Google adds later, reads as unspecified.
     */
    public static function fromApi(mixed $value): self
    {
        return self::tryFrom((string) $value) ?? self::Unspecified;
    }
}
