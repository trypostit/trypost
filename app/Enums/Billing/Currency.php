<?php

declare(strict_types=1);

namespace App\Enums\Billing;

enum Currency: string
{
    case Usd = 'usd';
    case Brl = 'brl';
}
