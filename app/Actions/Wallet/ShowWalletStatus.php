<?php

declare(strict_types=1);

namespace App\Actions\Wallet;

use App\Enums\SocialAccount\Platform;
use App\Enums\Wallet\Operation;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Wallet\WalletBilling;
use Illuminate\Http\Request;

class ShowWalletStatus
{
    /**
     * @return array{balance_micros: int, can_top_up: bool, needs_subscription: bool, owner_name: string, shows_empty_banner: bool}|null
     */
    public static function forPage(?User $user, Request $request): ?array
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
            'shows_empty_banner' => self::showsEmptyBanner($workspace, $request),
        ];
    }

    private static function showsEmptyBanner(Workspace $workspace, Request $request): bool
    {
        if ($request->routeIs('app.billing.*')) {
            return false;
        }

        if ($workspace->account->wallet->balance_micros >= Operation::XPostCreate->priceMicros()) {
            return false;
        }

        return $workspace->socialAccounts()->where('platform', Platform::X)->exists();
    }
}
