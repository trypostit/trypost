<?php

declare(strict_types=1);

namespace App\Enums\Inbox;

enum ResolveScope: string
{
    case Message = 'message';
    case Thread = 'thread';
    case Conversation = 'conversation';
    case All = 'all';
    case Older = 'older';

    public function needsMessage(): bool
    {
        return match ($this) {
            self::Message, self::Thread => true,
            self::Conversation, self::All, self::Older => false,
        };
    }

    public function coversTab(): bool
    {
        return match ($this) {
            self::All, self::Older => true,
            self::Message, self::Thread, self::Conversation => false,
        };
    }
}
