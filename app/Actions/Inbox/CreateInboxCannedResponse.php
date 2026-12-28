<?php

declare(strict_types=1);

namespace App\Actions\Inbox;

use App\Models\InboxCannedResponse;
use App\Models\Workspace;

class CreateInboxCannedResponse
{
    /** @param array{name: string, content: string} $data */
    public static function execute(Workspace $workspace, array $data): InboxCannedResponse
    {
        return $workspace->inboxCannedResponses()->create([
            'name' => data_get($data, 'name'),
            'content' => data_get($data, 'content'),
        ]);
    }
}
