<?php

declare(strict_types=1);

namespace App\Dto\Inbox;

use App\Dto\Inbox\Concerns\PagesBackToWatermark;

/**
 * The Bluesky notifications a comment or mention poll reads, dated by the time the AppView indexed them.
 */
final readonly class BlueskyNotificationsCursor implements PagedCursor
{
    use PagesBackToWatermark;
}
