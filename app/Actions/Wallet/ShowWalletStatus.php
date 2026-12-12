<?php

declare(strict_types=1);

namespace App\Actions\Wallet;

use App\Enums\SocialAccount\Platform;
use App\Models\Account;
use App\Models\User;
use App\Support\Wallet\WalletBilling;
use Illuminate\Support\Facades\Cache;

class ShowWalletStatus
{
    private const int CACHE_SECONDS = 60;

    /**
     * @return array{balance_micros: int, can_add_funds: bool, needs_subscription: bool, owner_name: string, has_x_channel: bool}|null
     */
    public static function forPage(?User $user): ?array
    {
        $workspace = $user?->currentWorkspace;

        if (blank($workspace) || ! WalletBilling::isEnabled()) {
            return null;
        }

        $account = $workspace->account;
        $managesBilling = $user->can('manageBilling', $account);
        $canFundWallet = $account->canFundWallet();

        return [
            ...self::cached($account),
            'can_add_funds' => $managesBilling && $canFundWallet,
            'needs_subscription' => $managesBilling && ! $canFundWallet,
            'has_x_channel' => $workspace->socialAccounts()->where('platform', Platform::X)->exists(),
        ];
    }

    public static function forget(string $accountId): void
    {
        Cache::forget(self::cacheKey($accountId));
    }

    /**
     * @return array{balance_micros: int, owner_name: string}
     */
    private static function cached(Account $account): array
    {
        return Cache::remember(
            self::cacheKey($account->id),
            now()->addSeconds(self::CACHE_SECONDS),
            fn (): array => [
                'balance_micros' => (int) $account->wallet()->value('balance_micros'),
                'owner_name' => (string) $account->owner()->value('name'),
            ],
        );
    }

    private static function cacheKey(string $accountId): string
    {
        return "wallet:status:{$accountId}";
    }
}
