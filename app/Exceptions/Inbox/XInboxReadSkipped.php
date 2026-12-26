<?php

declare(strict_types=1);

namespace App\Exceptions\Inbox;

use RuntimeException;

class XInboxReadSkipped extends RuntimeException
{
    private bool $forBalance = false;

    public static function inboxOff(): self
    {
        return new self('The X inbox is off for this channel.');
    }

    public static function insufficientBalance(): self
    {
        $exception = new self('The wallet cannot cover this X inbox read.');
        $exception->forBalance = true;

        return $exception;
    }

    public function isForBalance(): bool
    {
        return $this->forBalance;
    }
}
