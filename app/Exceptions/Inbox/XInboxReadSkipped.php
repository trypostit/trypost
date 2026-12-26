<?php

declare(strict_types=1);

namespace App\Exceptions\Inbox;

use RuntimeException;

class XInboxReadSkipped extends RuntimeException
{
    public function __construct(string $message, public readonly bool $forBalance = false)
    {
        parent::__construct($message);
    }

    public static function inboxOff(): self
    {
        return new self('The X inbox is off for this channel.');
    }

    public static function insufficientBalance(): self
    {
        return new self('The wallet cannot cover this X inbox read.', forBalance: true);
    }
}
