<?php

declare(strict_types=1);

namespace App\Dto\Inbox;

use App\Dto\Inbox\Concerns\PagesBackToWatermark;

/**
 * The Bluesky direct conversations read (`chat.bsky.convo.listConvos`).
 */
final readonly class BlueskyConvosCursor implements PagedCursor
{
    use PagesBackToWatermark;
}
