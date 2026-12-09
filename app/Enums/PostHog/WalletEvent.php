<?php

declare(strict_types=1);

namespace App\Enums\PostHog;

enum WalletEvent: string
{
    case ToppedUp = 'wallet.topped_up';
    case AutoTopUpFailed = 'wallet.auto_top_up_failed';
    case BalanceBlocked = 'wallet.balance_blocked';
}
