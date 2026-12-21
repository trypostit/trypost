<?php

declare(strict_types=1);

namespace App\Exceptions\Billing;

use App\Dto\Billing\PendingChannelCharge;
use Laravel\Cashier\Exceptions\IncompletePayment;
use RuntimeException;

class ChannelChargeRefused extends RuntimeException
{
    public ?PendingChannelCharge $awaitingConsent = null;

    public static function from(IncompletePayment $exception): self
    {
        return new self(__('billing.channels.errors.charge_refused'), previous: $exception);
    }

    public static function unconfirmed(PendingChannelCharge $charge): self
    {
        $exception = new self('The owner has not confirmed the new price yet.');
        $exception->awaitingConsent = $charge;

        return $exception;
    }

    public static function notCovered(): self
    {
        return new self('The plan does not cover this channel yet.');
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
