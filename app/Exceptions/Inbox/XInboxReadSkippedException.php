<?php

declare(strict_types=1);

namespace App\Exceptions\Inbox;

use RuntimeException;

class XInboxReadSkippedException extends RuntimeException
{
    public function __construct(string $message, public readonly bool $isForBalance = false)
    {
        parent::__construct($message);
    }

    public static function inboxDisabled(): self
    {
        return new self('The X inbox is disabled for this channel.');
    }

    public static function insufficientBalance(): self
    {
        return new self('The wallet cannot cover this X inbox read.', isForBalance: true);
    }
}
