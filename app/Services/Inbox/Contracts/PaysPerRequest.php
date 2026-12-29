<?php

declare(strict_types=1);

namespace App\Services\Inbox\Contracts;

use App\Dto\Inbox\SentMessage;
use App\Models\InboxConversation;
use App\Models\InboxMessage;
use App\Models\SocialAccount;
use Closure;

/**
 * A driver whose network bills every read and send: a backfill keeps the stored cursor, and a send that may have gone out is never sent again.
 */
interface PaysPerRequest
{
    /**
     * @param  Closure(): void  $markAttempted  runs once the send is charged, right before it goes out
     */
    public function replyPaid(SocialAccount $account, InboxMessage $parent, string $text, Closure $markAttempted): SentMessage;

    /**
     * @param  Closure(): void  $markAttempted  runs once the send is charged, right before it goes out
     */
    public function sendDirectMessagePaid(SocialAccount $account, InboxConversation $conversation, string $text, Closure $markAttempted): SentMessage;
}
