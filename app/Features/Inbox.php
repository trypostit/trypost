<?php

declare(strict_types=1);

namespace App\Features;

use App\Models\Account;
use Laravel\Pennant\Attributes\Name;

#[Name('inbox')]
class Inbox
{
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
