<?php

declare(strict_types=1);

namespace App\Dto\Inbox;

use App\Models\InboxConversation;
use App\Models\InboxMessage;

final readonly class ResolveTarget
{
    /**
     * @param  list<string>  $channelIds
     */
    public function __construct(
        public ?InboxMessage $message = null,
        public ?InboxConversation $conversation = null,
        public array $channelIds = [],
    ) {}
}
