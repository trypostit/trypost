<?php

declare(strict_types=1);

namespace App\Enums\Inbox;

use App\Models\InboxConversation;

enum OutboundMessageKind: string
{
    case Reply = 'reply';
    case DirectMessage = 'direct_message';

    public static function in(InboxConversation $conversation): self
    {
        if ($conversation->isDirectMessage()) {
            return self::DirectMessage;
        }

        return self::Reply;
    }
}
