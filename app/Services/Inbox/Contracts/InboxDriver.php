<?php

declare(strict_types=1);

namespace App\Services\Inbox\Contracts;

use App\Dto\Inbox\InboxSyncRead;
use App\Enums\Inbox\ConversationKind;
use App\Enums\Inbox\ReplyLengthUnit;
use App\Models\SocialAccount;
use Carbon\CarbonImmutable;

interface InboxDriver
{
    /** @return list<ConversationKind> */
    public function conversationKinds(): array;

    public function poll(SocialAccount $account, ConversationKind $kind, ?string $cursor, CarbonImmutable $since): InboxSyncRead;

    public function maxReplyLength(SocialAccount $account): int;

    public function replyLengthUnit(): ReplyLengthUnit;

    public function prefillsMention(): bool;
}
