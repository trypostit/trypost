<?php

declare(strict_types=1);

namespace App\Enums\PostHog;

enum ChannelBillingEvent: string
{
    case ChannelsChanged = 'billing.channels_changed';
    case LegacyMoved = 'billing.legacy_moved';
    case ReviewMoved = 'billing.channels_review_moved';
    case ReviewReduced = 'billing.channels_review_reduced';
    case ReviewCancelled = 'billing.channels_review_cancelled';
}
