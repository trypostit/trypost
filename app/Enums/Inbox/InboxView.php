<?php

declare(strict_types=1);

namespace App\Enums\Inbox;

enum InboxView: string
{
    case Post = 'post';
    case List = 'list';
    case Messages = 'messages';

    public static function forTab(InboxTab $tab, self $requested): self
    {
        return match ($tab) {
            InboxTab::Mentions => self::List,
            InboxTab::Messages => self::Messages,
            InboxTab::Comments => $requested,
        };
    }

    public function listsConversations(): bool
    {
        return match ($this) {
            self::Post, self::Messages => true,
            self::List => false,
        };
    }
}
