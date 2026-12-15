<?php

declare(strict_types=1);

namespace App\Support\Wallet;

final class WalletBilling
{
    public const int LOW_BALANCE_MICROS = 5_000_000;

    public const int TOP_UP_MIN_DOLLARS = 10;

    public const int TOP_UP_MAX_DOLLARS = 1000;

    public const array TOP_UP_PRESET_DOLLARS = [10, 25, 50, 100];

    public static function balanceTabUrl(): string
    {
        return route('app.billing.index', ['tab' => 'balance']);
    }

    public static function topUpReturnUrl(): string
    {
        return route('app.billing.index', ['tab' => 'balance', 'topped_up' => 1]);
    }

    public static function isEnabled(): bool
    {
        return (bool) config('trypost.wallet.enabled');
    }
}
