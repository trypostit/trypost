<?php

declare(strict_types=1);

namespace App\Actions\Wallet;

use App\Models\Account;
use App\Models\User;
use App\Models\Workspace;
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

        $account = self::accountOf($user, $workspace);
        $managesBilling = $user->can('manageBilling', $account);
        $canTopUpWallet = $user->can('topUpWallet', $account);

        return [
            'balance_micros' => $account->wallet->balance_micros,
            'balance' => Micros::formatBalance($account->wallet->balance_micros),
            'owner_name' => self::ownerName($user, $account, $managesBilling),
            'can_top_up' => $canTopUpWallet,
            'needs_subscription' => $managesBilling && ! $canTopUpWallet,
        ];
    }

    /** The user's own account instance, so the page's other props reuse its wallet and subscriptions. */
    private static function accountOf(User $user, Workspace $workspace): Account
    {
        if ($workspace->account_id === $user->account_id) {
            $workspace->setRelation('account', $user->account);
        }

        return $workspace->account;
    }

    private static function ownerName(User $user, Account $account, bool $managesBilling): string
    {
        if ($managesBilling) {
            return (string) $user->name;
        }

        return (string) $account->owner()->value('name');
    }
}
