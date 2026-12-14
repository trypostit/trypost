<?php

declare(strict_types=1);

namespace App\Dto\Wallet;

use App\Enums\Billing\Currency;
use App\Models\Wallet;

final readonly class AutoTopUpReservation
{
    private function __construct(public ?Wallet $wallet = null, public ?Currency $missingRateFor = null, public bool $limitReached = false, public int $monthTotalMicros = 0) {}

    public static function reserved(Wallet $wallet): self
    {
        return new self(wallet: $wallet);
    }

    public static function nothing(): self
    {
        return new self;
    }

    public static function missingRate(Currency $currency): self
    {
        return new self(missingRateFor: $currency);
    }

    public static function monthlyLimitReached(int $monthTotalMicros): self
    {
        return new self(limitReached: true, monthTotalMicros: $monthTotalMicros);
    }
}
