<?php

declare(strict_types=1);

namespace App\Exceptions\Wallet;

use RuntimeException;
use Throwable;

class ExchangeRateUnavailableException extends RuntimeException
{
    public function __construct(?Throwable $previous = null)
    {
        parent::__construct('Stripe gave no rate from dollars to reais.', previous: $previous);
    }
}
