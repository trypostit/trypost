<?php

declare(strict_types=1);

namespace App\Mcp\Concerns;

use App\Features\Inbox;

trait RegistersWithInbox
{
    public function shouldRegister(): bool
    {
        return Inbox::isEnabled();
    }
}
