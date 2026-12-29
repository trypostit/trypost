<?php

declare(strict_types=1);

namespace App\Dto\Inbox;

use Illuminate\Support\Collection;

final readonly class MastodonFeeds
{
    /**
     * @param  Collection<int, array<string, mixed>>  $notifications
     * @param  Collection<int, array<string, mixed>>  $statuses
     */
    public function __construct(
        public Collection $notifications,
        public Collection $statuses,
        public ?string $newestNotification,
        public ?string $newestStatus,
    ) {}
}
