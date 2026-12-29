<?php

declare(strict_types=1);

namespace App\Dto\Inbox;

use App\Dto\Inbox\Concerns\PagesBackToWatermark;

/**
 * The Instagram account's tags read (`/{ig-user}/tags`).
 */
final readonly class InstagramTagsCursor implements PagedCursor
{
    use PagesBackToWatermark;
}
