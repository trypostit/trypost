<?php

declare(strict_types=1);

namespace App\Dto\Inbox;

use Carbon\CarbonInterface;

final readonly class MastodonThreadRead
{
    /**
     * @param  list<IncomingMessage>  $messages
     * @param  list<string>  $backlog
     */
    private function __construct(
        public array $messages,
        public array $backlog,
        public ?CarbonInterface $retryAt,
    ) {}

    /** @param  list<IncomingMessage>  $messages */
    public static function complete(array $messages): self
    {
        return new self($messages, [], null);
    }

    /**
     * @param  list<IncomingMessage>  $messages
     * @param  list<string>  $backlog
     */
    public static function stoppedBefore(array $messages, array $backlog): self
    {
        return new self($messages, $backlog, null);
    }

    /**
     * @param  list<IncomingMessage>  $messages
     * @param  list<string>  $backlog
     */
    public static function stoppedUntil(array $messages, array $backlog, CarbonInterface $retryAt): self
    {
        return new self($messages, $backlog, $retryAt);
    }
}
