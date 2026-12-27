<?php

declare(strict_types=1);

namespace App\Events;

interface ChangesInbox
{
    public string $workspaceId { get; }
}
