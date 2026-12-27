<?php

declare(strict_types=1);

namespace App\Dto\Inbox;

final readonly class MetaConversationRead
{
    /**
     * @param  list<IncomingMessage>  $messages
     * @param  list<string>  $readMessageIds
     */
    private function __construct(
        public array $messages,
        public array $readMessageIds,
        public bool $isComplete,
    ) {}

    /**
     * @param  list<IncomingMessage>  $messages
     * @param  list<string>  $readMessageIds
     */
    public static function complete(array $messages, array $readMessageIds): self
    {
        return new self($messages, $readMessageIds, true);
    }

    /**
     * @param  list<IncomingMessage>  $messages
     * @param  list<string>  $readMessageIds
     */
    public static function stoppedAtBudget(array $messages, array $readMessageIds): self
    {
        return new self($messages, $readMessageIds, false);
    }
}
