<?php

declare(strict_types=1);

namespace App\Observers;

use App\Http\Resources\App\InboxCannedResponsesResource;
use App\Models\InboxCannedResponse;

/**
 * Bumps the workspace's canned responses version whenever one is saved or
 * deleted, so edits within the same second still change the inbox's
 * `cannedResponses` once-prop key.
 */
class InboxCannedResponseVersionObserver
{
    public function saved(InboxCannedResponse $cannedResponse): void
    {
        InboxCannedResponsesResource::bumpVersion($cannedResponse->workspace_id);
    }

    public function deleted(InboxCannedResponse $cannedResponse): void
    {
        InboxCannedResponsesResource::bumpVersion($cannedResponse->workspace_id);
    }
}
