<?php

declare(strict_types=1);

namespace App\Exceptions\Billing;

use Laravel\Cashier\Exceptions\IncompletePayment;
use RuntimeException;

class ChannelChargeRefused extends RuntimeException
{
    public static function from(IncompletePayment $exception): self
    {
        return new self(__('billing.channels.errors.charge_refused'), previous: $exception);
    }
}
