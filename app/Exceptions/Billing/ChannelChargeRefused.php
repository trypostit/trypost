<?php

declare(strict_types=1);

namespace App\Exceptions\Billing;

use App\Dto\Billing\PendingChannelCharge;
use App\Enums\Billing\ChannelRefusalReason;
use RuntimeException;
use Throwable;

class ChannelChargeRefused extends RuntimeException
{
    public ?PendingChannelCharge $awaitingConsent = null;

    private ChannelRefusalReason $reason = ChannelRefusalReason::NotCovered;

    public static function chargeRefused(?Throwable $previous = null): self
    {
        $refusal = new self(__('billing.channels.errors.charge_refused'), previous: $previous);
        $refusal->reason = ChannelRefusalReason::ChargeRefused;

        return $refusal;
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

    public static function ownerMustMove(string $owner): self
    {
        return new self(__('billing.channels.errors.owner_must_move', ['owner' => $owner]));
    }

    public static function pastDue(): self
    {
        $refusal = new self(__('billing.channels.errors.past_due'));
        $refusal->reason = ChannelRefusalReason::PastDue;

        return $refusal;
    }

    public static function subscribe(): self
    {
        return new self(__('billing.channels.errors.subscribe'));
    }

    public function reason(): ChannelRefusalReason
    {
        return $this->reason;
    }

    public function moveMessage(): string
    {
        if ($this->reason === ChannelRefusalReason::PastDue) {
            return $this->getMessage();
        }

        return __('billing.channels.errors.move_refused');
    }
}
