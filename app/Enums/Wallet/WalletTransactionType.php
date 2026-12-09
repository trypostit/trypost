<?php

declare(strict_types=1);

namespace App\Enums\Wallet;

enum WalletTransactionType: string
{
    case TopUp = 'top_up';
    case AutoTopUp = 'auto_top_up';
    case Charge = 'charge';
    case Refund = 'refund';
    case Adjustment = 'adjustment';
}
