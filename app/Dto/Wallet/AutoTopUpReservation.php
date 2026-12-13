<?php

declare(strict_types=1);

namespace App\Dto\Wallet;

use App\Enums\Billing\Currency;
use App\Models\Wallet;

final readonly class AutoTopUpReservation
{
    public function __construct(public ?Wallet $wallet = null, public ?Currency $missingRateFor = null, public bool $limitReached = false) {}
}
