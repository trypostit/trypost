<?php

declare(strict_types=1);

namespace App\Listeners\Inbox;

use App\Actions\Inbox\CalculateInboxScore;
use App\Events\ChangesInbox;

class ForgetInboxScore
{
    public function handle(ChangesInbox $event): void
    {
        CalculateInboxScore::forget($event->workspaceId);
    }
}
