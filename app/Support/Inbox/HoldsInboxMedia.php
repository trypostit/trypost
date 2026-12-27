<?php

declare(strict_types=1);

namespace App\Support\Inbox;

interface HoldsInboxMedia
{
    /**
     * @return array<string, mixed>
     */
    public function inboxMediaSource(): array;

    /**
     * @param  array<string, mixed>  $source
     * @return list<string>
     */
    public function inboxMediaSlots(array $source): array;

    public function inboxMediaOwnerColumn(): string;

    public function inboxConversationKey(): string;

    public function inboxWorkspaceId(): ?string;
}
