<?php

declare(strict_types=1);

namespace App\Exceptions\Wallet;

use RuntimeException;

class InsufficientBalanceException extends RuntimeException
{
    public function __construct(public readonly int $neededMicros, public readonly int $balanceMicros)
    {
        parent::__construct("The wallet holds {$balanceMicros} micros and the charge needs {$neededMicros}.");
    }
}
