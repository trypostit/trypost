<?php

declare(strict_types=1);

namespace App\Actions\Inbox;

use App\Models\InboxCannedResponse;

class DeleteInboxCannedResponse
{
    public static function execute(InboxCannedResponse $cannedResponse): void
    {
        $cannedResponse->delete();
    }
}
