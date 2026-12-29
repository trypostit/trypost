<?php

declare(strict_types=1);

namespace App\Exceptions\Inbox;

final class XInboxSwitchedOffException extends XInboxReadSkippedException
{
    public function __construct()
    {
        parent::__construct('The X inbox is disabled for this channel.');
    }
}
