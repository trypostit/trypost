<?php

declare(strict_types=1);

namespace App\Enums\Inbox;

enum OutboundMessageKind: string
{
    case Reply = 'reply';
    case DirectMessage = 'direct_message';
}
