<?php

declare(strict_types=1);

namespace App\Enums\Billing;

enum ChannelRefusalReason: string
{
    case NotCovered = 'not_covered';
    case ChargeRefused = 'charge_refused';
    case PastDue = 'past_due';
}
