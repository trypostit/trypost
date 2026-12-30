<?php

declare(strict_types=1);

namespace App\Actions\Wallet;

use App\Models\User;
use App\Support\Wallet\Micros;
use App\Support\Wallet\WalletBilling;

class ShowBalanceLostWithAccount
{
    public static function execute(User $user): ?string
    {
        if (! WalletBilling::isEnabled()) {
            return null;
        }

        if (! $user->isAccountOwner()) {
            return null;
        }

        $balanceMicros = $user->account->wallet->balance_micros;

        if ($balanceMicros < Micros::fromCents(1)) {
            return null;
        }

        return Micros::formatBalance($balanceMicros);
    }
}
