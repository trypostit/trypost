<?php

declare(strict_types=1);

namespace App\Enums\Admin\Wallet;

enum AdjustmentDirection: string
{
    case Credit = 'credit';
    case Debit = 'debit';

    public function signed(int $micros): int
    {
        return match ($this) {
            self::Credit => $micros,
            self::Debit => -$micros,
        };
    }
}
