<?php

declare(strict_types=1);

namespace App\Enums\PostHog;

enum WalletEvent: string
{
    case ToppedUp = 'wallet.topped_up';
}
