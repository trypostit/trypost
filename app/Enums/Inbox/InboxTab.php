<?php

declare(strict_types=1);

namespace App\Enums\Inbox;

use App\Enums\SocialAccount\Platform;

enum InboxTab: string
{
    case Comments = 'comments';
    case Mentions = 'mentions';
    case Messages = 'messages';

    public const DEFAULT = self::Comments;

    /** @return list<ConversationKind> */
    public function conversationKinds(): array
    {
        return match ($this) {
            self::Comments => [ConversationKind::Comment, ConversationKind::Review],
            self::Mentions => [ConversationKind::Mention],
            self::Messages => [ConversationKind::DirectMessage],
        };
    }

    public static function forKind(ConversationKind $kind): self
    {
        return match ($kind) {
            ConversationKind::Comment, ConversationKind::Review => self::Comments,
            ConversationKind::Mention => self::Mentions,
            ConversationKind::DirectMessage => self::Messages,
        };
    }

    /**
     * Whether a network's driver reads this tab's kinds.
     */
    public function isSyncedOn(Platform $platform): bool
    {
        return collect($this->conversationKinds())->contains(fn (ConversationKind $kind): bool => $platform->isInboxKindEnabled($kind));
    }

    /** @return list<string> */
    public function kindValues(): array
    {
        return collect($this->conversationKinds())->map(fn (ConversationKind $kind): string => $kind->value)->all();
    }
}
