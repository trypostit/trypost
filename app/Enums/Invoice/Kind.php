<?php

declare(strict_types=1);

namespace App\Enums\Invoice;

enum Kind: string
{
    case Subscription = 'subscription';

    case Wallet = 'wallet';
}
