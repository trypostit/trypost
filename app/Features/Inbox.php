<?php

declare(strict_types=1);

namespace App\Features;

use App\Enums\SocialAccount\Platform;
use App\Models\Account;
use Laravel\Pennant\Attributes\Name;

#[Name('inbox')]
class Inbox
{
    public function before(?Account $account): ?bool
    {
        if (! Platform::hasInboxNetworks()) {
            return false;
        }

        if (config('trypost.self_hosted')) {
            return true;
        }

        if (filled($account) && ! $account->hasAppAccess()) {
            return false;
        }

        return null;
    }

    public function resolve(Account $account): bool
    {
        return false;
    }
}
