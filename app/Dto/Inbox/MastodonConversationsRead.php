<?php

declare(strict_types=1);

namespace App\Dto\Inbox;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * The direct messages of the conversations read, and the time of the last
 * conversation read (null when none was).
 */
final readonly class MastodonConversationsRead
{
    /** @param  list<IncomingMessage>  $messages */
    private function __construct(
        public array $messages,
        public ?CarbonImmutable $newest,
        public ?CarbonInterface $retryAt,
    ) {}

    /** @param  list<IncomingMessage>  $messages */
    public static function complete(array $messages, ?CarbonImmutable $newest): self
    {
        return new self($messages, $newest, null);
    }

    /** @param  list<IncomingMessage>  $messages */
    public static function stoppedUntil(array $messages, ?CarbonImmutable $newest, CarbonInterface $retryAt): self
    {
        return new self($messages, $newest, $retryAt);
    }
}
