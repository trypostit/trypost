<?php

declare(strict_types=1);

namespace App\Actions\Wallet;

use App\Enums\SocialAccount\Platform;
use App\Models\User;
use App\Support\Wallet\WalletBilling;

class ShowWalletStatus
{
    /**
     * @return array{balance_micros: int, can_top_up: bool, needs_subscription: bool, owner_name: string, has_x_channel: bool}|null
     */
    public static function forPage(?User $user): ?array
    {
        $workspace = $user?->currentWorkspace;

        if (blank($workspace) || ! WalletBilling::isEnabled()) {
            return null;
        }

        $account = $workspace->account;
        $managesBilling = $user->can('manageBilling', $account);
        $canTopUpWallet = $user->can('topUpWallet', $account);

        return [
            'balance_micros' => $account->wallet->balance_micros,
            'owner_name' => (string) $account->owner()->value('name'),
            'can_top_up' => $canTopUpWallet,
            'needs_subscription' => $managesBilling && ! $canTopUpWallet,
            'has_x_channel' => $workspace->socialAccounts()->where('platform', Platform::X)->exists(),
        ];
    }
}
