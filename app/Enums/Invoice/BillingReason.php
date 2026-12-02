<?php

declare(strict_types=1);

namespace App\Enums\Invoice;

use Stripe\Invoice as StripeInvoice;

enum BillingReason: string
{
    case AutomaticPendingInvoiceItemInvoice = StripeInvoice::BILLING_REASON_AUTOMATIC_PENDING_INVOICE_ITEM_INVOICE;
    case Manual = StripeInvoice::BILLING_REASON_MANUAL;
    case QuoteAccept = StripeInvoice::BILLING_REASON_QUOTE_ACCEPT;
    case Subscription = StripeInvoice::BILLING_REASON_SUBSCRIPTION;
    case SubscriptionCreate = StripeInvoice::BILLING_REASON_SUBSCRIPTION_CREATE;
    case SubscriptionCycle = StripeInvoice::BILLING_REASON_SUBSCRIPTION_CYCLE;
    case SubscriptionThreshold = StripeInvoice::BILLING_REASON_SUBSCRIPTION_THRESHOLD;
    case SubscriptionUpdate = StripeInvoice::BILLING_REASON_SUBSCRIPTION_UPDATE;
    case Upcoming = StripeInvoice::BILLING_REASON_UPCOMING;
}
