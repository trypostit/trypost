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

    public static function unconfirmed(): self
    {
        return new self(__('billing.channels.errors.confirm'));
    }

    public static function ownerMustAdd(string $owner): self
    {
        return new self(__('billing.channels.errors.owner_must_add', ['owner' => $owner]));
    }

    public static function pastDue(): self
    {
        return new self(__('billing.channels.errors.past_due'));
    }

    public static function subscribe(): self
    {
        return new self(__('billing.channels.errors.subscribe'));
    }
}
