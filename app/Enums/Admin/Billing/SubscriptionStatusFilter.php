<?php

declare(strict_types=1);

namespace App\Enums\Admin\Billing;

use App\Models\Subscription;
use Carbon\CarbonInterface;
use Stripe\Subscription as StripeSubscription;

/**
 * A subscription with an end is cancelling or canceled whatever its Stripe
 * status; a status no group names (unpaid, paused) is in All only.
 */
enum SubscriptionStatusFilter: string
{
    case All = 'all';
    case Active = 'active';
    case Cancelling = 'cancelling';
    case PastDue = 'past_due';
    case Trialing = 'trialing';
    case Canceled = 'canceled';

    public static function forSubscription(Subscription $subscription, CarbonInterface $now): ?self
    {
        if ($subscription->hasEndedAsOf($now)) {
            return self::Canceled;
        }

        if (filled($subscription->ends_at)) {
            return self::Cancelling;
        }

        if ($subscription->stripe_status === StripeSubscription::STATUS_ACTIVE) {
            return self::Active;
        }

        if ($subscription->stripe_status === StripeSubscription::STATUS_PAST_DUE) {
            return self::PastDue;
        }

        if ($subscription->stripe_status === StripeSubscription::STATUS_TRIALING) {
            return self::Trialing;
        }

        return null;
    }
}
