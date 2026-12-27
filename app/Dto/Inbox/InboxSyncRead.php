<?php

declare(strict_types=1);

namespace App\Dto\Inbox;

use Carbon\CarbonInterface;
use Throwable;

final readonly class InboxSyncRead
{
    /**
     * @param  list<IncomingMessage>  $messages
     * @param  CarbonInterface|null  $retryAt  when a poll stopped at the network's limit, when that limit lifts
     * @param  bool  $isPartial  the poll stopped at its budget and the cursor resumes where it stopped
     * @param  bool  $isUnfunded  the poll stopped because the wallet could not cover a read
     * @param  Throwable|null  $failure  what stopped the poll after it read the messages it hands back
     */
    public function __construct(
        public array $messages,
        public ?string $cursor,
        public ?CarbonInterface $retryAt = null,
        public bool $isPartial = false,
        public bool $isUnfunded = false,
        public ?Throwable $failure = null,
    ) {}
}
