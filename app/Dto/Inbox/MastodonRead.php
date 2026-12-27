<?php

declare(strict_types=1);

namespace App\Dto\Inbox;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

final readonly class MastodonRead
{
    /**
     * @param  list<IncomingMessage>  $messages
     * @param  list<string>  $backlog
     */
    public function __construct(
        public array $messages,
        public array $backlog = [],
        public ?CarbonInterface $retryAt = null,
        public ?CarbonImmutable $newest = null,
    ) {}
}
