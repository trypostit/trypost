<?php

declare(strict_types=1);

namespace App\Dto\Inbox;

use App\Models\InboxMessage;

final readonly class UpsertedInboxMessage
{
    /**
     * @param  list<string>  $leftConversationIds  the conversations its thread left on this upsert
     */
    public function __construct(
        public InboxMessage $message,
        public array $leftConversationIds,
    ) {}

    public function changedAnything(): bool
    {
        if ($this->message->wasRecentlyCreated || $this->message->wasChanged()) {
            return true;
        }

        return filled($this->leftConversationIds);
    }

    /**
     * @return list<string>
     */
    public function touchedConversationIds(): array
    {
        return [$this->message->inbox_conversation_id, ...$this->leftConversationIds];
    }
}
