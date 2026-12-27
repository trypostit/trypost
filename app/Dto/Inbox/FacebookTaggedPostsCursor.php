<?php

declare(strict_types=1);

namespace App\Dto\Inbox;

use App\Dto\Inbox\Concerns\PagesBackToWatermark;

/**
 * The Facebook Page's tagged posts read (`/{page}/tagged`).
 */
final readonly class FacebookTaggedPostsCursor implements PagedCursor
{
    use PagesBackToWatermark;
}
