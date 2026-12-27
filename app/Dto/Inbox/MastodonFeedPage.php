<?php

declare(strict_types=1);

namespace App\Dto\Inbox;

use Illuminate\Support\Collection;

final readonly class MastodonFeedPage
{
    /** @param  Collection<int, array<string, mixed>>  $items */
    public function __construct(
        public Collection $items,
        public ?string $newestId,
    ) {}
}
