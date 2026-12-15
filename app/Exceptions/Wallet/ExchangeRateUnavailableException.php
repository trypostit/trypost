<?php

declare(strict_types=1);

namespace App\Exceptions\Wallet;

use App\Enums\Billing\Currency;
use RuntimeException;

class ExchangeRateUnavailableException extends RuntimeException
{
    public function __construct(Currency $currency)
    {
        $code = str($currency->value)->upper();

        parent::__construct("Stripe gave no rate from USD to {$code}.");
    }
}
