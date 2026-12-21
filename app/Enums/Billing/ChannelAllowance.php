<?php

declare(strict_types=1);

namespace App\Enums\Billing;

enum ChannelAllowance: string
{
    case Free = 'free';
    case Charge = 'charge';
    case MovePlan = 'move_plan';
    case Subscribe = 'subscribe';
    case Unlimited = 'unlimited';

    public function coversWithoutCharge(): bool
    {
        return match ($this) {
            self::Free, self::Unlimited => true,
            self::Charge, self::MovePlan, self::Subscribe => false,
        };
    }

    public function needsConsent(): bool
    {
        return match ($this) {
            self::Charge, self::MovePlan => true,
            self::Free, self::Subscribe, self::Unlimited => false,
        };
    }
}
