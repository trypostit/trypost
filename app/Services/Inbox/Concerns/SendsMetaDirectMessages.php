<?php

declare(strict_types=1);

namespace App\Services\Inbox\Concerns;

use App\Dto\Inbox\MessageLimit;
use App\Dto\Inbox\SentMessage;
use App\Enums\Inbox\ConversationKind;
use App\Models\InboxConversation;
use App\Models\SocialAccount;
use App\Services\Inbox\InboxDrivers;
use App\Services\Inbox\Meta\MetaDirectMessages;
use Carbon\CarbonImmutable;

/**
 * The direct message half of a Meta inbox driver (DirectMessageDriver and SendsDirectMessages).
 */
trait SendsMetaDirectMessages
{
    public function sendDirectMessage(SocialAccount $account, InboxConversation $conversation, string $text): SentMessage
    {
        return app(MetaDirectMessages::class)->send($account, $conversation, $text);
    }

    public function directMessageText(InboxConversation $conversation, string $text): string
    {
        return $text;
    }

    public function directMessageLimit(SocialAccount $account): MessageLimit
    {
        return app(MetaDirectMessages::class)->limit($account);
    }

    public function hasReplyWindow(): bool
    {
        return true;
    }

    public function replyWindowEndsAt(?CarbonImmutable $lastInboundAt): ?CarbonImmutable
    {
        return app(MetaDirectMessages::class)->windowEndsAt($lastInboundAt);
    }

    /**
     * The webhook fields that deliver this channel's messages, while its
     * driver reads direct messages and the channel granted their scopes.
     *
     * @return list<string>
     */
    protected function directMessageWebhookFields(SocialAccount $account, string ...$fields): array
    {
        if (! app(InboxDrivers::class)->readsKind($account->platform, ConversationKind::DirectMessage)) {
            return [];
        }

        if (! $account->hasInboxAccessFor(ConversationKind::DirectMessage)) {
            return [];
        }

        return $fields;
    }
}
