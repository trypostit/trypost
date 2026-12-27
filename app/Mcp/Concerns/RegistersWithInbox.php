<?php

declare(strict_types=1);

namespace App\Mcp\Concerns;

use App\Enums\SocialAccount\Platform;
use App\Features\Inbox;
use Laravel\Pennant\Feature;

trait RegistersWithInbox
{
    public function shouldRegister(): bool
    {
        return Platform::inboxModuleEnabled() && Feature::active(Inbox::class);
    }
}
