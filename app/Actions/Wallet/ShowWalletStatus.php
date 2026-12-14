<?php

declare(strict_types=1);

namespace App\Actions\Wallet;

use App\Models\User;
use App\Support\Wallet\Micros;
use App\Support\Wallet\WalletBilling;

class ShowWalletStatus
{
    /**
     * @return array{balance_micros: int, balance: string, can_top_up: bool, needs_subscription: bool, owner_name: string}|null
     */
    public static function forPage(?User $user): ?array
    {
        if (! WalletBilling::isEnabled()) {
            return null;
        }

        $workspace = $user?->currentWorkspace;

        if (blank($workspace)) {
            return null;
        }

        $account = $workspace->account;
        $managesBilling = $user->can('manageBilling', $account);
        $canTopUpWallet = $user->can('topUpWallet', $account);

        return [
            'balance_micros' => $account->wallet->balance_micros,
            'balance' => Micros::format($account->wallet->balance_micros),
            'owner_name' => (string) $account->owner()->value('name'),
            'can_top_up' => $canTopUpWallet,
            'needs_subscription' => $managesBilling && ! $canTopUpWallet,
        ];
    }
}
