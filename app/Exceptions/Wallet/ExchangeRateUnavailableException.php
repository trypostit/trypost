<?php

declare(strict_types=1);

namespace App\Exceptions\Wallet;

use RuntimeException;

class ExchangeRateUnavailableException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Stripe gave no rate from dollars to reais.');
    }
}
