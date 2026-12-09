<?php

declare(strict_types=1);

namespace App\Support\Wallet;

final class WalletBilling
{
    public const int LOW_BALANCE_MICROS = 5_000_000;

    public static function applies(): bool
    {
        return ! config('trypost.self_hosted');
    }
}
