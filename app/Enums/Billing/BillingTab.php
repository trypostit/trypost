<?php

declare(strict_types=1);

namespace App\Enums\Billing;

enum BillingTab: string
{
    case Plan = 'plan';
    case Invoices = 'invoices';
}
