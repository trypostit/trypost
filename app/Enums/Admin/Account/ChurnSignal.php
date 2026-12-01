<?php

declare(strict_types=1);

namespace App\Enums\Admin\Account;

enum ChurnSignal: string
{
    case Cancelling = 'cancelling';
    case PastDue = 'past_due';
    case Dormant = 'dormant';
    case PostingPaused = 'posting_paused';
    case NeverPosted = 'never_posted';
    case NoChannels = 'no_channels';
    case ChannelsDisconnected = 'channels_disconnected';
    case PostingDropped = 'posting_dropped';
    case PostsFailing = 'posts_failing';

    /** How much the signal adds to an account's risk score. */
    public function weight(): int
    {
        return match ($this) {
            self::Cancelling, self::PastDue => 3,
            self::Dormant, self::NeverPosted, self::NoChannels, self::ChannelsDisconnected => 2,
            self::PostingPaused, self::PostingDropped, self::PostsFailing => 1,
        };
    }
}
