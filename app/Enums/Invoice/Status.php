<?php

declare(strict_types=1);

namespace App\Enums\Invoice;

use Stripe\Invoice as StripeInvoice;

enum Status: string
{
    case Draft = StripeInvoice::STATUS_DRAFT;
    case Open = StripeInvoice::STATUS_OPEN;
    case Paid = StripeInvoice::STATUS_PAID;
    case Uncollectible = StripeInvoice::STATUS_UNCOLLECTIBLE;
    case Void = StripeInvoice::STATUS_VOID;
}
