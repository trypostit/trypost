<?php

declare(strict_types=1);

namespace App\Mcp\Concerns;

use App\Features\Inbox;
use Laravel\Pennant\Feature;

trait RegistersWithInbox
{
    public function shouldRegister(): bool
    {
        return Feature::active(Inbox::class);
    }
}
