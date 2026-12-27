<?php

declare(strict_types=1);

namespace App\Dto\Inbox;

use App\Dto\Inbox\Concerns\PagesBackToWatermark;

/**
 * The channel's own Bluesky records a comment or mention poll reads, dated by the time its client wrote them.
 */
final readonly class BlueskyRecordsCursor implements PagedCursor
{
    use PagesBackToWatermark;
}
