<?php

declare(strict_types=1);

namespace App\Dto\Inbox;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

final readonly class BlueskyFeedRead
{
    /**
     * @param  Collection<int, array<string, mixed>>  $items
     */
    public function __construct(
        public ResumableCursor $place,
        public Collection $items,
        public ?CarbonImmutable $newest,
        public ?string $after,
    ) {}

    public function stoppedEarly(): bool
    {
        return filled($this->after);
    }

    public function next(): ?string
    {
        return $this->place->next($this->after, $this->newest);
    }
}
