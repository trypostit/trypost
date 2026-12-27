<?php

declare(strict_types=1);

namespace App\Features;

use App\Enums\SocialAccount\Platform;
use App\Models\Account;
use Laravel\Pennant\Attributes\Name;
use Laravel\Pennant\Feature;

#[Name('inbox')]
class Inbox
{
    /**
     * The inbox is open for the current workspace's account: a network's
     * inbox is on for this install and the account has the feature.
     */
    public static function isEnabled(): bool
    {
        if (! Platform::hasInboxNetworks()) {
            return false;
        }

        return Feature::active(self::class);
    }

    public function before(?Account $account): ?bool
    {
        if (config('trypost.self_hosted')) {
            return true;
        }

        return null;
    }

    public function resolve(Account $account): bool
    {
        return false;
    }
}
