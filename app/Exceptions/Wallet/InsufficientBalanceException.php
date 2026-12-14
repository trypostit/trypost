<?php

declare(strict_types=1);

namespace App\Exceptions\Wallet;

use RuntimeException;

class InsufficientBalanceException extends RuntimeException
{
    public ?string $userMessage = null;

    public function __construct(public readonly int $costMicros, public readonly int $balanceMicros)
    {
        parent::__construct("The wallet holds {$balanceMicros} micros and the charge needs {$costMicros}.");
    }

    public function forUser(string $userMessage): static
    {
        $this->userMessage = $userMessage;

        return $this;
    }
}
