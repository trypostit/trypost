<?php

declare(strict_types=1);

namespace App\Exceptions\Inbox;

final class XInboxReadUnfundedException extends XInboxReadSkippedException
{
    public function __construct()
    {
        parent::__construct('The wallet cannot cover this X inbox read.');
    }
}
