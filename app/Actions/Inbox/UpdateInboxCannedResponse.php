<?php

declare(strict_types=1);

namespace App\Actions\Inbox;

use App\Models\InboxCannedResponse;

class UpdateInboxCannedResponse
{
    /** @param array{name: string, content: string} $data */
    public static function execute(InboxCannedResponse $cannedResponse, array $data): InboxCannedResponse
    {
        $cannedResponse->update([
            'name' => data_get($data, 'name'),
            'content' => data_get($data, 'content'),
        ]);

        return $cannedResponse;
    }
}
