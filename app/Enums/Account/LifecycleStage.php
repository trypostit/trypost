<?php

declare(strict_types=1);

namespace App\Enums\Account;

enum LifecycleStage: string
{
    case Churned = 'churned';
    case SignedUp = 'signed_up';
    case Onboarding = 'onboarding';
    case Connected = 'connected';
    case Active = 'active';
    case AtRisk = 'at_risk';
    case Dormant = 'dormant';

    /** @return list<self> The stages of an account that has the app: every stage but churned and signed up. */
    public static function appAccessStages(): array
    {
        return [self::Onboarding, self::Connected, self::Active, self::AtRisk, self::Dormant];
    }
}
