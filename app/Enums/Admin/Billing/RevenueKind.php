<?php

declare(strict_types=1);

namespace App\Enums\Admin\Billing;

use App\Enums\Invoice\BillingReason;
use App\Enums\Invoice\Kind;
use App\Models\Invoice;

/**
 * New is a subscription's first charge, whatever Stripe calls it: a trial
 * with a card is first charged by a `subscription_cycle` invoice.
 */
enum RevenueKind: string
{
    case New = 'new';
    case Renewal = 'renewal';
    case PlanChange = 'plan_change';
    case Wallet = 'wallet';
    case Other = 'other';

    public static function forInvoice(Invoice $invoice, bool $isFirstCharge): self
    {
        if ($invoice->kind === Kind::Wallet) {
            return self::Wallet;
        }

        if ($isFirstCharge) {
            return self::New;
        }

        if ($invoice->billing_reason === BillingReason::SubscriptionCycle) {
            return self::Renewal;
        }

        if ($invoice->billing_reason === BillingReason::SubscriptionUpdate) {
            return self::PlanChange;
        }

        return self::Other;
    }

    public function label(): string
    {
        return match ($this) {
            self::New => 'New subscriptions',
            self::Renewal => 'Renewals',
            self::PlanChange => 'Plan changes',
            self::Wallet => 'Balance top-ups',
            self::Other => 'Other',
        };
    }
}
