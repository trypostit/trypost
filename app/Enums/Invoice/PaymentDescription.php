<?php

declare(strict_types=1);

namespace App\Enums\Invoice;

enum PaymentDescription: string
{
    case Started = 'started';

    case Renewal = 'renewal';

    case PlanChange = 'plan_change';

    case TopUp = 'top_up';

    case Subscription = 'subscription';

    public static function of(Kind $kind, ?BillingReason $reason): self
    {
        if ($kind === Kind::Wallet) {
            return self::TopUp;
        }

        return match ($reason) {
            BillingReason::SubscriptionCreate => self::Started,
            BillingReason::SubscriptionCycle => self::Renewal,
            BillingReason::SubscriptionUpdate => self::PlanChange,
            BillingReason::AutomaticPendingInvoiceItemInvoice,
            BillingReason::Manual,
            BillingReason::QuoteAccept,
            BillingReason::Subscription,
            BillingReason::SubscriptionThreshold,
            BillingReason::Upcoming,
            null => self::Subscription,
        };
    }
}
